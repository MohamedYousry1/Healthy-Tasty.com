<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        $this->forceTestEnvironment();
        parent::setUp();
    }

    private function forceTestEnvironment(): void
    {
        $values = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => 'mysql',
            'DB_PORT' => '3306',
            'DB_DATABASE' => 'healthy_testy_test',
            'DB_USERNAME' => 'healthy',
            'DB_PASSWORD' => 'healthy',
            'DB_URL' => '',
            'CACHE_STORE' => 'redis',
            'REDIS_HOST' => 'redis',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'SESSION_DRIVER' => 'array',
        ];
        foreach ($values as $key => $value) {
            putenv($key.'='.$value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
        \Illuminate\Support\Env::enablePutenv();
    }
}
