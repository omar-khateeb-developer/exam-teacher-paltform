<?php

namespace App\Support\Tenancy;

class TenantPaths
{
    public static function cacheKey(int $organizationId, string $key): string
    {
        return "org:{$organizationId}:{$key}";
    }

    public static function storageDirectory(int $organizationId, string $module): string
    {
        $cleanModule = trim(str_replace(['..', '\\'], ['', '/'], $module), '/');

        return "tenants/{$organizationId}/{$cleanModule}";
    }

    public static function reverbMonitorChannel(int $organizationId, int $examinationId): string
    {
        return "private-org.{$organizationId}.exam.{$examinationId}.monitor";
    }
}
