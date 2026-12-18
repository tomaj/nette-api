<?php

declare(strict_types=1);

namespace Tests;

/** Who may call the endpoint. The tokens are the ones ApiTestCase puts into FakeTokenRepository. */
final class AuthorizationTest extends ApiTestCase
{
    public function testMissingToken(): void
    {
        $this->api()->get('/api/v1/articles?id=1')
            ->send()
            ->assertStatus(401)
            ->assertJsonPath('message', 'Authorization header HTTP_Authorization is not set');
    }

    public function testTokenWorksOnlyFromItsAddress(): void
    {
        $request = $this->api()->get('/api/v1/articles?id=1')->withToken('office-token');

        $request->withIp('10.0.0.1')->send()->assertOk();
        $request->withIp('192.168.0.9')->send()->assertStatus(401);
    }

    public function testCallerWithoutAToken(): void
    {
        // asUser() stands for the authorization, for the tests that are not about it
        $this->api()->get('/api/v1/articles?id=1')
            ->asUser(7)
            ->send()
            ->assertOk();
    }
}
