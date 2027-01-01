# Kiltau.NotFoundMonitor

A backend module for Neos CMS, *Management → Not found*, that lists requested addresses that don't exist, suggests a target page and creates the redirect.

![The list of missing addresses with filters on the left, suggested target pages and the redirect form of one address opened](Documentation/not-found-monitor.png)

## Requirements

- Neos 9.2 or later (9.x), MySQL or MariaDB
- A redirect storage for `neos/redirecthandler`, such as `neos/redirecthandler-databasestorage`

## Installation

Run these in the root of your Neos installation:

```bash
composer require kiltau/not-found-monitor neos/redirecthandler-databasestorage
./flow flow:cache:flush
./flow doctrine:migrate
./flow resource:publish
```

Then run the cleanup daily, for example with cron:

```bash
./flow notfound:cleanup
```

## What is recorded

A `GET` or `HEAD` request for an unknown or hidden page is counted, unless a redirect answers it. There is one entry per host and path, with the latest referrer.

- No IP address, user agent or cookie is stored. Query strings are removed, as are user names and passwords in referrers.
- `*.php`, `wp-*`, `.env*`, `.git`, `neos/*` and paths over 500 characters are not recorded.
- There are at most 5,000 entries. When full, only listed addresses are counted.
- The cleanup removes entries not requested for 90 days.
- A redirected address that is requested again becomes open: its redirect is gone. An ignored one stays ignored.

## Suggestions and redirects

Suggested are pages of the live site, in the language of the requested path, with a similar path or title. Any other page or address can be chosen. A node type can be left out of the suggestions:

```yaml
'Vendor.Site:Document.NotFoundPage':
  options:
    notFoundMonitor:
      suggest: false
```

A redirect (301 or 302) applies to the host of the entry and takes effect at once. Addresses that `Neos.RedirectHandler` rejects are marked and can only be ignored or deleted. With `neos/redirecthandler-ui` installed, redirects can be edited there.

## Access

| Privilege | Allows | Default role |
|---|---|---|
| `Kiltau.NotFoundMonitor:Backend.Module.Management.NotFoundMonitor` | Open the module | `Neos.Neos:AbstractEditor` |
| `Kiltau.NotFoundMonitor:Manage` | Create redirects, ignore and delete entries | `Neos.Neos:LivePublisher` |

Entries of a site are only listed for and changed by users who may read its site node. A host without a domain of its own counts to the site that Neos serves for it. Without a site node, only administrators see the entries.

## Configuration

```yaml
Kiltau:
  NotFoundMonitor:
    # shell patterns. With a slash compared with the whole path, without with every segment.
    # false records what a default pattern matches.
    ignoredPaths:
      '*.php': true
      'old-shop/*': true
    maximumRequests: 5000
    retentionDays: 90
```

## Limits

- Files that the web server answers itself never reach the module. Many configurations do that for scripts, styles, images and fonts.
- Responses served by a full page cache or CDN are not counted.
- A 404 that a controller returns for a matched route is not recorded.
- The host of a request is taken as sent. Configure the web server to answer only for your own hosts, so that others can't fill the list.
- Only pages in the live workspace are suggested.

## Development

The module is built on `kiltau/module-ui`. The built files in `Resources/Public/` are committed: after changing a source, run `npm install && npm run build` in the package directory.

The tests in `Tests/Unit/` need nothing but PHPUnit. Those in `Tests/Functional/` run with Flow's functional test setup. They need MariaDB or MySQL, so set `driver: 'pdo_mysql'` and the database of your choice under `Neos.Flow.persistence.backendOptions` in `Configuration/Testing/Settings.yaml`. **Use a database of its own: it gets changed.** The tests bring their own content repository, node types and sites.

```bash
FLOW_CONTEXT=Testing bin/phpunit -c Build/BuildEssentials/PhpUnit/FunctionalTests.xml <path to the package>/Tests/Functional
```

## License

[MIT](LICENSE)
