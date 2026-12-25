<?php

declare(strict_types=1);

namespace RainbowDrive\User;

enum AlertType: string
{
    case TRAFFIC_WARNING = 'traffic_warning';
    case TRAFFIC_EXHAUSTED = 'traffic_exhausted';
    case STORAGE_WARNING = 'storage_warning';
    case STORAGE_EXHAUSTED = 'storage_exhausted';
    case TRAFFIC_ANOMALY_OWNER = 'traffic_anomaly_owner';
    case TRAFFIC_ANOMALY_VISITOR = 'traffic_anomaly_visitor';
}
