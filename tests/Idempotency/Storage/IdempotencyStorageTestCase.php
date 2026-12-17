<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Idempotency\Storage;

use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Idempotency\IdempotencyRecord;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface;
use Tomaj\NetteApi\Idempotency\StoredResponse;

/**
 * What every storage of idempotency keys does (issue #201): one request holds a key, the others see that it runs or get
 * its kept response, and a key is free again after its time.
 */
abstract class IdempotencyStorageTestCase extends TestCase
{
    abstract protected function storage(): IdempotencyStorageInterface;

    /**
     * Lets the given seconds pass for the storage: a storage with a clock moves it, Redis waits
     */
    abstract protected function advance(float $seconds): void;

    public function testAFreeKeyIsHeldByTheFirstRequestAndTheOthersSeeThatItRuns(): void
    {
        $storage = $this->storage();

        $this->assertNull($storage->acquire('key', 'fingerprint-1', 'token-1', 60));
        $this->assertEquals(new IdempotencyRecord('fingerprint-1'), $storage->acquire('key', 'fingerprint-1', 'token-2', 60));
        $this->assertEquals(new IdempotencyRecord('fingerprint-1'), $storage->acquire('key', 'fingerprint-2', 'token-3', 60), 'the fingerprint of the first request is kept');
        $this->assertNull($storage->acquire('other', 'fingerprint-2', 'token-3', 60), 'another key is free');
    }

    public function testTheSavedResponseIsReturnedToEveryLaterRequest(): void
    {
        $storage = $this->storage();
        $response = new StoredResponse(201, ['Content-Type' => ['application/json'], 'X-Multi' => ['a', 'b']], "{\"id\":1}\n\x00\xff binary");

        $storage->acquire('key', 'fingerprint', 'token', 60);
        $storage->save('key', 'token', $response, 3600);

        $this->assertEquals(new IdempotencyRecord('fingerprint', $response), $storage->acquire('key', 'fingerprint', 'token-2', 60));
        $this->assertEquals(new IdempotencyRecord('fingerprint', $response), $storage->acquire('key', 'another', 'token-3', 60));
    }

    public function testAResponseWithoutHeadersAndBodyIsKept(): void
    {
        $storage = $this->storage();
        $storage->acquire('key', 'fingerprint', 'token', 60);
        $storage->save('key', 'token', new StoredResponse(204, [], ''), 3600);

        $kept = $storage->acquire('key', 'fingerprint', 'token-2', 60);

        $this->assertEquals(new IdempotencyRecord('fingerprint', new StoredResponse(204, [], '')), $kept);
        $this->assertSame(204, $kept?->response?->status);
        $this->assertSame([], $kept->response->headers);
        $this->assertSame('', $kept->response->body);
    }

    public function testOnlyTheRequestThatHoldsTheKeySavesItsResponse(): void
    {
        $storage = $this->storage();
        $storage->acquire('key', 'fingerprint', 'token', 60);

        $storage->save('key', 'another-token', new StoredResponse(200, [], 'foreign'), 3600);
        $this->assertEquals(new IdempotencyRecord('fingerprint'), $storage->acquire('key', 'fingerprint', 'token-2', 60), 'the first request still runs');

        $storage->save('missing', 'token', new StoredResponse(200, [], 'never acquired'), 3600);
        $this->assertNull($storage->acquire('missing', 'fingerprint', 'token', 60), 'a key that was not acquired stays free');
    }

    public function testAReleasedKeyIsFreeAgain(): void
    {
        $storage = $this->storage();
        $storage->acquire('key', 'fingerprint', 'token', 60);

        $storage->release('key', 'another-token');
        $this->assertEquals(new IdempotencyRecord('fingerprint'), $storage->acquire('key', 'fingerprint', 'token-2', 60), 'only the holder releases');

        $storage->release('key', 'token');
        $this->assertNull($storage->acquire('key', 'fingerprint-2', 'token-2', 60));
        $this->assertEquals(new IdempotencyRecord('fingerprint-2'), $storage->acquire('key', 'fingerprint', 'token', 60));

        $storage->release('never-acquired', 'token');
        $this->assertNull($storage->acquire('never-acquired', 'fingerprint', 'token', 60));
    }

    public function testAKeptResponseIsNotReleased(): void
    {
        $storage = $this->storage();
        $response = new StoredResponse(200, [], 'kept');
        $storage->acquire('key', 'fingerprint', 'token', 60);
        $storage->save('key', 'token', $response, 3600);

        $storage->release('key', 'token');
        $storage->save('key', 'token', new StoredResponse(200, [], 'second save'), 3600);

        $this->assertEquals(new IdempotencyRecord('fingerprint', $response), $storage->acquire('key', 'fingerprint', 'token-2', 60));
    }

    public function testAKeptResponseExpiresAfterItsTtl(): void
    {
        $storage = $this->storage();
        $response = new StoredResponse(200, [], 'kept');
        $storage->acquire('key', 'fingerprint', 'token', 60);
        $storage->save('key', 'token', $response, 2);

        $this->advance(0.5);
        $this->assertEquals(new IdempotencyRecord('fingerprint', $response), $storage->acquire('key', 'fingerprint', 'token-2', 60), 'kept longer than the lock of 60 seconds would be free, shorter than the ttl');

        $this->advance(2.0);
        $this->assertNull($storage->acquire('key', 'fingerprint-2', 'token-2', 60), 'after the ttl the key is new');
    }

    public function testAKeyOfARequestThatNeverFinishedIsFreeAfterItsLock(): void
    {
        $storage = $this->storage();
        $storage->acquire('key', 'fingerprint', 'token', 2);

        $this->advance(0.5);
        $this->assertEquals(new IdempotencyRecord('fingerprint'), $storage->acquire('key', 'fingerprint', 'token-2', 60));

        $this->advance(2.0);
        $this->assertNull($storage->acquire('key', 'fingerprint-2', 'token-2', 60), 'the lock of the first request expired');

        $storage->save('key', 'token', new StoredResponse(200, [], 'too late'), 3600);
        $storage->release('key', 'token');
        $this->assertEquals(new IdempotencyRecord('fingerprint-2'), $storage->acquire('key', 'fingerprint', 'token-3', 60), 'the late first request does not touch the key of the second one');
    }

    public function testALateSaveAfterTheLockExpiredKeepsNothing(): void
    {
        $storage = $this->storage();
        $storage->acquire('key', 'fingerprint', 'token', 1);

        $this->advance(1.5);
        $storage->save('key', 'token', new StoredResponse(200, [], 'too late'), 3600);

        $this->assertNull($storage->acquire('key', 'fingerprint', 'token-2', 60));
    }
}
