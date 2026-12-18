<?php

declare(strict_types=1);

namespace Tests;

/** What the endpoint answers. */
final class HandlerTest extends ApiTestCase
{
    public function testFound(): void
    {
        $this->api()->get('/api/v1/articles?id=1')
            ->withToken('test-token')
            ->send()
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=utf-8')
            ->assertJsonPath('id', 1)
            ->assertJson(['title' => 'Hello nette-api']);
    }

    public function testNotFound(): void
    {
        $this->api()->get('/api/v1/articles')
            ->withQuery(['id' => 999])
            ->withToken('test-token')
            ->send()
            ->assertStatus(404)
            ->assertJsonPath('message', 'Article not found');
    }
}
