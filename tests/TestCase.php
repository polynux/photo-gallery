<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        foreach (config('filesystems.disks') as $disk => $config) {
            if ($config['driver'] === 'local') {
                Storage::fake($disk);
            }
        }
    }
}
