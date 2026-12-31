<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Domain;

enum Status: string
{
    case Open = 'open';
    case Redirected = 'redirected';
    case Ignored = 'ignored';
}
