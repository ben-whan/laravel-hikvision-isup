<?php

declare(strict_types=1);

namespace BenWhan\Camera\Tests;

use BenWhan\Camera\Camera;
use BenWhan\Camera\Cameras;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CameraTest extends TestCase
{
    private array $history = [];

    private function camera(array $gateway = [], Response ...$responses): Camera
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $devices = ['demo' => [
            'origin' => 'https://camera.example:8443',
            'username' => 'demo',
            'password' => 'test-only',
            'gateway' => $gateway,
        ]];

        return (new Cameras($devices, new Client(['handler' => $stack])))->device('demo');
    }

    public function testDirectPreviewUsesDedicatedRtspPortAndStream(): void
    {
        $camera = $this->camera();
        self::assertSame('rtsp://camera.example:554/Streaming/channels/101', $camera->preview());
        self::assertSame('rtsp://camera.example:554/Streaming/channels/1702', $camera->preview(17, true));
    }

    public function testInvalidChannelFailsBeforeNetwork(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->camera()->snapshot(0);
    }

    public function testSnapshotUsesDigestAndReturnsImage(): void
    {
        // A single generated black pixel; no device imagery is used.
        $jpeg = base64_decode(
            '/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAMCAgMCAgMDAwMEAwMEBQgFBQQEBQoHBwYIDAoMDAsKCwsNDhIQDQ4R'.
            'DgsLEBYQERMUFRUVDA8XGBYUGBIUFRT/2wBDAQMEBAUEBQkFBQkUDQsNFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQU'.
            'FBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBT/wAARCAABAAEDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAA'.
            'AAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAk'.
            'M2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKT'.
            'lJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QA'.
            'HwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdh'.
            'cRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hp'.
            'anN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk'.
            '5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwD8qqKKKAP/2Q==', true
        );
        $camera = $this->camera([], new Response(200, [], $jpeg));
        self::assertSame($jpeg, $camera->snapshot(2));
        self::assertSame('/ISAPI/Streaming/channels/201/picture', $this->history[0]['request']->getUri()->getPath());
        self::assertSame('digest', $this->history[0]['options']['auth'][2]);
    }

    public function testSnapshotRejectsDeviceErrorPage(): void
    {
        $this->expectException(RuntimeException::class);
        $this->camera([], new Response(200, [], '<error/>'))->snapshot();
    }

    public function testGatewayPreviewUsesConfiguredFieldAndBearer(): void
    {
        $camera = $this->camera([
            'preview' => 'https://gateway.example/preview/{stream}',
            'preview_field' => 'hls',
            'token' => 'test-only',
        ], new Response(200, [], '{"hls":"https://media.example/demo.m3u8"}'));
        self::assertSame('https://media.example/demo.m3u8', $camera->preview(2, true));
        self::assertSame('/preview/202', $this->history[0]['request']->getUri()->getPath());
        self::assertSame('Bearer test-only', $this->history[0]['request']->getHeaderLine('Authorization'));
    }

    public function testTalkSessionIsOpenedAndClosedOnExplicitChannel(): void
    {
        $camera = $this->camera([
            'talk_open' => 'https://gateway.example/{channel}/sessions',
            'talk_close' => 'https://gateway.example/{channel}/close',
        ], new Response(201, [], '{"session_id":"demo-1","websocket_url":"wss://media.example/audio"}'), new Response(204));
        $session = $camera->openTalk(3);
        self::assertSame('wss://media.example/audio', $session['websocket_url']);
        $camera->closeTalk($session['session_id'], 3);
        self::assertSame('POST', $this->history[0]['request']->getMethod());
        self::assertSame('/3/close', $this->history[1]['request']->getUri()->getPath());
        self::assertSame(['session_id' => 'demo-1'], json_decode((string) $this->history[1]['request']->getBody(), true));
    }

    public function testGatewayCannotRedirectOrExposeRawError(): void
    {
        $this->expectExceptionMessage('Camera request failed (HTTP 302).');
        $this->camera(['snapshot' => 'https://gateway.example/snap'], new Response(302, ['Location' => 'https://other.example'], 'private detail'))->snapshot();
    }

    public function testUnknownCameraFailsClosed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Cameras([], new Client()))->device('missing');
    }
}
