<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Kiltau\NotFoundMonitor\Domain\RecordedRequest;
use Kiltau\NotFoundMonitor\Domain\Status;
use Neos\Flow\Annotations as Flow;

/**
 * The table of recorded requests, one row for each host and path
 */
#[Flow\Scope('singleton')]
class RequestStore
{
    private const string TABLE = 'kiltau_notfound_request';

    public function __construct(
        private readonly Connection $dbal,
    ) {
    }

    /**
     * Counts a request. When the table is full, only addresses it already lists are counted.
     *
     * @param string $referrer empty keeps the one already known
     */
    public function record(string $host, string $path, string $referrer, \DateTimeImmutable $now, int $maximumRows): void
    {
        $hash = self::hash($host, $path);
        if ($this->get($hash) === null
            && (int)$this->dbal->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE) >= $maximumRows
        ) {
            return;
        }
        // a redirected address that is requested again has lost its redirect
        $this->dbal->executeStatement(
            'INSERT INTO ' . self::TABLE . ' (hash, host, path, hits, first_seen, last_seen, referrer, status)
                VALUES (:hash, :host, :path, 1, :now, :now, :referrer, :open)
                ON DUPLICATE KEY UPDATE
                    hits = hits + 1,
                    last_seen = VALUES(last_seen),
                    referrer = IF(VALUES(referrer) = \'\', referrer, VALUES(referrer)),
                    status = IF(status = :redirected, VALUES(status), status)',
            [
                'hash' => $hash,
                'host' => $host,
                'path' => $path,
                'now' => self::format($now),
                'referrer' => $referrer,
                'open' => Status::Open->value,
                'redirected' => Status::Redirected->value,
            ]
        );
    }

    public function get(string $hash): ?RecordedRequest
    {
        $row = $this->dbal->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE hash = :hash', ['hash' => $hash]);
        return $row === false ? null : self::request($row);
    }

    /**
     * Most requested first
     *
     * @param list<string> $hosts those to look at
     * @param bool|null $hasReferrer NULL for both
     * @return list<RecordedRequest>
     */
    public function find(array $hosts, ?Status $status, ?string $host, string $text, ?bool $hasReferrer, int $limit, int $offset): array
    {
        [$where, $parameters, $types] = self::conditions($hosts, $status, $host, $text, $hasReferrer);
        return array_map(self::request(...), $this->dbal->fetchAllAssociative(
            'SELECT * FROM ' . self::TABLE . $where . ' ORDER BY hits DESC, last_seen DESC, hash
                LIMIT ' . $limit . ' OFFSET ' . $offset,
            $parameters,
            $types
        ));
    }

    /**
     * @param list<string> $hosts
     */
    public function count(array $hosts, ?Status $status, ?string $host, string $text, ?bool $hasReferrer): int
    {
        [$where, $parameters, $types] = self::conditions($hosts, $status, $host, $text, $hasReferrer);
        return (int)$this->dbal->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . $where, $parameters, $types);
    }

    /**
     * @return list<string>
     */
    public function hosts(): array
    {
        return $this->dbal->fetchFirstColumn('SELECT DISTINCT host FROM ' . self::TABLE . ' ORDER BY host');
    }

    /**
     * @param list<string> $hosts
     * @return array<string,int> by status, without those that no address has
     */
    public function countByStatus(array $hosts, ?string $host, string $text, ?bool $hasReferrer): array
    {
        return $this->countBy('status', self::conditions($hosts, null, $host, $text, $hasReferrer));
    }

    /**
     * @param list<string> $hosts
     * @return array<string,int> by host, without those that no address matches
     */
    public function countByHost(array $hosts, ?Status $status, string $text, ?bool $hasReferrer): array
    {
        return $this->countBy('host', self::conditions($hosts, $status, null, $text, $hasReferrer));
    }

    /**
     * @param list<string> $hosts
     * @return array{with: int, without: int} addresses with and without a referrer
     */
    public function countByReferrer(array $hosts, ?Status $status, ?string $host, string $text): array
    {
        $counts = $this->countBy('(referrer <> \'\')', self::conditions($hosts, $status, $host, $text, null));
        return ['with' => $counts[1] ?? 0, 'without' => $counts[0] ?? 0];
    }

    public function setStatus(string $hash, Status $status): void
    {
        $this->dbal->update(self::TABLE, ['status' => $status->value], ['hash' => $hash]);
    }

    public function delete(string $hash): void
    {
        $this->dbal->delete(self::TABLE, ['hash' => $hash]);
    }

    /**
     * @return int how many were removed
     */
    public function removeNotSeenSince(\DateTimeImmutable $date): int
    {
        return (int)$this->dbal->executeStatement(
            'DELETE FROM ' . self::TABLE . ' WHERE last_seen < :date',
            ['date' => self::format($date)]
        );
    }

    /**
     * @param array{string, array<string,string|list<string>>, array<string,int>} $conditions
     * @return array<int|string,int>
     */
    private function countBy(string $expression, array $conditions): array
    {
        [$where, $parameters, $types] = $conditions;
        return array_map('intval', $this->dbal->fetchAllKeyValue(
            'SELECT ' . $expression . ', COUNT(*) FROM ' . self::TABLE . $where . ' GROUP BY 1',
            $parameters,
            $types
        ));
    }

    private static function hash(string $host, string $path): string
    {
        // neither can contain a line break, so different pairs never give the same text
        return hash('sha256', $host . "\n" . $path);
    }

    /**
     * @param list<string> $hosts
     * @return array{string, array<string,string|list<string>>, array<string,int>}
     */
    private static function conditions(array $hosts, ?Status $status, ?string $host, string $text, ?bool $hasReferrer): array
    {
        // none at all without a host, and SQL has no empty list
        $conditions = [$hosts === [] ? 'FALSE' : 'host IN (:hosts)'];
        $parameters = $hosts === [] ? [] : ['hosts' => $hosts];
        $types = $hosts === [] ? [] : ['hosts' => ArrayParameterType::STRING];
        if ($status !== null) {
            $conditions[] = 'status = :status';
            $parameters['status'] = $status->value;
        }
        if ($host !== null) {
            $conditions[] = 'host = :host';
            $parameters['host'] = $host;
        }
        if ($text !== '') {
            $conditions[] = '(LOWER(path) LIKE :text OR LOWER(referrer) LIKE :text)';
            $parameters['text'] = '%' . addcslashes(mb_strtolower($text), '%_\\') . '%';
        }
        if ($hasReferrer !== null) {
            $conditions[] = $hasReferrer ? 'referrer <> \'\'' : 'referrer = \'\'';
        }
        return [' WHERE ' . implode(' AND ', $conditions), $parameters, $types];
    }

    /**
     * @param array<string,mixed> $row
     */
    private static function request(array $row): RecordedRequest
    {
        $utc = new \DateTimeZone('UTC');
        return new RecordedRequest(
            $row['hash'],
            $row['host'],
            $row['path'],
            (int)$row['hits'],
            new \DateTimeImmutable($row['first_seen'], $utc),
            new \DateTimeImmutable($row['last_seen'], $utc),
            $row['referrer'],
            Status::from($row['status']),
        );
    }

    private static function format(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
