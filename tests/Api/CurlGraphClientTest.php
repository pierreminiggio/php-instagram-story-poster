<?php

declare(strict_types=1);

namespace PierreMiniggio\InstagramStoryPosterTest\Api;

use PHPUnit\Framework\TestCase;
use PierreMiniggio\InstagramStoryPoster\Api\CurlGraphClient;
use PierreMiniggio\InstagramStoryPoster\Api\GraphException;

final class CurlGraphClientTest extends TestCase
{
    public function testAnOkAnswerIsDecoded(): void
    {
        $this->assertSame(['id' => '123'], CurlGraphClient::decode('{"id":"123"}', 200));
    }

    public function testAnErrorAnswerCarriesCodeAndSubcode(): void
    {
        try {
            CurlGraphClient::decode('{"error":{"message":"Invalid token","code":190,"error_subcode":460}}', 400);
            $this->fail('A GraphException was expected.');
        } catch (GraphException $e) {
            $this->assertSame(190, $e->graphCode);
            $this->assertSame(460, $e->subcode);
            $this->assertSame('Graph API error 190/460: Invalid token', $e->getMessage());
            $this->assertTrue($e->isDefinitiveAnswer());
            $this->assertFalse($e->transient);
        }
    }

    public function testTheUserMessageIsPreferred(): void
    {
        try {
            CurlGraphClient::decode('{"error":{"message":"Technical","error_user_msg":"Readable","code":100}}', 400);
            $this->fail('A GraphException was expected.');
        } catch (GraphException $e) {
            $this->assertSame('Graph API error 100: Readable', $e->getMessage());
        }
    }

    public function testRateLimitErrorsAreTransient(): void
    {
        try {
            CurlGraphClient::decode('{"error":{"message":"Too many calls","code":4}}', 400);
            $this->fail('A GraphException was expected.');
        } catch (GraphException $e) {
            $this->assertTrue($e->transient);
        }
    }

    public function testSomethingThatIsNotJsonIsNotADefinitiveAnswer(): void
    {
        try {
            CurlGraphClient::decode('<html>Bad gateway</html>', 502);
            $this->fail('A GraphException was expected.');
        } catch (GraphException $e) {
            $this->assertFalse($e->isDefinitiveAnswer());
            $this->assertTrue($e->transient);
        }
    }

    public function testAnHttpErrorWithoutBodyIsNotADefinitiveAnswer(): void
    {
        try {
            CurlGraphClient::decode('{}', 500);
            $this->fail('A GraphException was expected.');
        } catch (GraphException $e) {
            $this->assertFalse($e->isDefinitiveAnswer());
        }
    }

    public function testOnlyHttpsUrlsAreSent(): void
    {
        $this->expectException(GraphException::class);
        $this->expectExceptionMessage('Only https URLs are allowed.');

        (new CurlGraphClient())->post('http://graph.facebook.com/v23.0/1/media', []);
    }
}
