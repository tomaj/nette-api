<?php

declare(strict_types=1);

namespace Tests;

/** The params are read and checked as in a real request. */
final class ParamsTest extends ApiTestCase
{
    public function testMissingIdIsRefused(): void
    {
        $this->api()->get('/api/v1/articles')
            ->withToken('test-token')
            ->send()
            ->assertValidationError('id');
    }

    public function testIdHasToBeANumber(): void
    {
        $this->api()->get('/api/v1/articles?id=first')
            ->withToken('test-token')
            ->send()
            ->assertValidationError('id');
    }
}
