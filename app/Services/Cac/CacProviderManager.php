<?php

namespace App\Services\Cac;

use App\Contracts\CacProviderInterface;
use App\Models\CacProviderSetting;
use RuntimeException;

class CacProviderManager
{
    public function mode(): string
    {
        if (config('cac.live')) {
            return 'live';
        }

        return config('cac.provider') === 'mock' && app()->environment(['local', 'testing']) ? 'development' : 'sandbox';
    }

    public function featureEnabled(string $feature): bool
    {
        if (! config('cac.live')) {
            return true;
        }
        $setting = CacProviderSetting::where('provider', 'cac_vas')->first();

        return $setting ? $setting->enabled && (bool) data_get($setting->feature_flags, $feature, false) : true;
    }

    public function provider(): CacProviderInterface
    {
        if (config('cac.live')) {
            $setting = CacProviderSetting::where('provider', 'cac_vas')->first();
            if ($setting && ! $setting->enabled) {
                throw new RuntimeException('CAC live integration is disabled by platform policy.');
            }

            return new CacVasProvider($setting?->credentials ?? []);
        }

        if (config('cac.provider') === 'mock' && app()->environment(['local', 'testing'])) {
            return new CacMockProvider;
        }

        return new CacSandboxProvider;
    }
}
