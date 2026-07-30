<?php

declare(strict_types=1);

namespace Shared\Deletion\Enum;

enum MetricsEventsEnum: string
{
    case DETACH = 'detach';
    case DELETE_CHILD = 'deleteChild';
    case DELETE_ROOT = 'deleteRoot';
}
