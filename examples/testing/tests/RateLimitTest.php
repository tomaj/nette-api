<?php

declare(strict_types=1);

namespace Tests;

/** tests.neon allows two requests in a minute and keeps the clock still. */
final class RateLimitTest extends ApiTestCase
{
    public function testLimitAndTheNextWindow(): void
    {
        $request = $this->api()->get('/api/v1/articles?id=1')->withToken('test-token');

        $request->send()->assertOk();
        $request->send()->assertOk();
        $request->send()->assertRateLimited(60);

        $this->clock()->advance('1 minute');
        $request->send()->assertOk();
    }
}
