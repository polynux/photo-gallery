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

        foreach (['local', 'private', 'photo', 'thumbnails', 'public'] as $disk) {
            Storage::fake($disk);
        }
    }
}
