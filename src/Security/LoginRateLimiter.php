<?php

declare(strict_types=1);

namespace RainbowDrive\Security;

final class LoginRateLimiter
{
    public static function isAllowed(string $scope, string $ip, int $limit, int $windowSeconds): bool
    {
        return self::update($scope, $ip, $limit, $windowSeconds, false, false);
    }

    public static function recordFailure(string $scope, string $ip, int $limit, int $windowSeconds): bool
    {
        return self::update($scope, $ip, $limit, $windowSeconds, true, false);
    }

    public static function reset(string $scope, string $ip, int $limit, int $windowSeconds): bool
    {
        return self::update($scope, $ip, $limit, $windowSeconds, false, true);
    }

    private static function update(string $scope, string $ip, int $limit, int $windowSeconds, bool $recordFailure, bool $reset): bool
    {
        $limit = max(1, $limit);
        $windowSeconds = max(60, $windowSeconds);
        $directory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . 'rainbow_login_limits_'
            . substr(hash('sha256', __DIR__), 0, 16);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            return false;
        }

        $scopeKey = hash('sha256', strtolower(trim($scope)));
        $ipKey = hash('sha256', trim($ip));
        $path = $directory . DIRECTORY_SEPARATOR . $scopeKey . '.json';
        $handle = @fopen($path, 'c+');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            return false;
        }

        $now = time();
        $windowStart = $now - $windowSeconds;
        rewind($handle);
        $stored = stream_get_contents($handle);
        $decoded = json_decode(is_string($stored) ? $stored : '', true);
        $eventsByIp = is_array($decoded) ? $decoded : [];
        foreach ($eventsByIp as $eventKey => $storedEvents) {
            $storedEvents = is_array($storedEvents) ? $storedEvents : [];
            $storedEvents = array_values(array_filter(
                $storedEvents,
                static fn (mixed $timestamp): bool => is_int($timestamp) && $timestamp > $windowStart && $timestamp <= $now
            ));
            if ($storedEvents !== []) {
                $eventsByIp[$eventKey] = $storedEvents;
            } else {
                unset($eventsByIp[$eventKey]);
            }
        }

        $events = $eventsByIp[$ipKey] ?? [];

        if ($reset) {
            unset($eventsByIp[$ipKey]);
        } elseif ($recordFailure) {
            $events[] = $now;
            $eventsByIp[$ipKey] = $events;
        }

        $allowed = count($events) < $limit;
        if (count($eventsByIp) > 4096) {
            uasort($eventsByIp, static function (array $left, array $right): int {
                return (int) end($left) <=> (int) end($right);
            });
            while (count($eventsByIp) > 4096) {
                array_shift($eventsByIp);
            }
        }
        rewind($handle);
        ftruncate($handle, 0);
        fwrite($handle, json_encode($eventsByIp) ?: '{}');
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);
        @chmod($path, 0600);
        return $allowed;
    }
}
