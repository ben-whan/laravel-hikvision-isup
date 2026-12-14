<?php

declare(strict_types=1);

namespace BenWhan\Camera;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Uri;
use InvalidArgumentException;
use RuntimeException;

final class Camera
{
    private const JPEG_LIMIT = 16 * 1024 * 1024;

    public function __construct(private array $settings, private ClientInterface $http)
    {
    }

    public function preview(int $channel = 1, bool $substream = false): string
    {
        $id = $this->streamId($channel, $substream);
        if ($this->gateway('preview')) {
            $data = $this->gatewayJson('preview', $id);
            $field = $this->settings['gateway']['preview_field'] ?? 'playback_url';

            return $this->url($data[$field] ?? null, ['https', 'http', 'rtsp']);
        }

        $origin = new Uri($this->origin());
        $port = $this->settings['rtsp_port'] ?? 554;
        if (!is_int($port) || $port < 1 || $port > 65535) {
            throw new InvalidArgumentException('Invalid RTSP port.');
        }

        return (string) $origin->withScheme('rtsp')->withPort($port)->withPath('/Streaming/channels/'.$id);
    }

    public function snapshot(int $channel = 1, bool $substream = false): string
    {
        $id = $this->streamId($channel, $substream);
        if ($this->gateway('snapshot')) {
            $url = $this->endpoint('snapshot', $id);
            $options = $this->gatewayOptions();
        } else {
            $url = $this->origin().'/ISAPI/Streaming/channels/'.$id.'/picture';
            $options = [];
            if (($this->settings['username'] ?? '') !== '') {
                $options['auth'] = [$this->settings['username'], $this->settings['password'] ?? '', 'digest'];
            }
        }

        $options['headers']['Accept'] = 'image/jpeg';
        $image = $this->request('GET', $url, $options, self::JPEG_LIMIT);
        $info = @getimagesizefromstring($image);
        if (($info[2] ?? null) !== IMAGETYPE_JPEG || !str_ends_with($image, "\xff\xd9")) {
            throw new RuntimeException('Camera returned an invalid JPEG.');
        }

        return $image;
    }

    /** @return array{session_id: string, websocket_url: string} */
    public function openTalk(int $channel = 1): array
    {
        $id = $this->streamId($channel, false);
        $this->endpoint('talk_close', $id);
        $data = $this->gatewayJson('talk_open', $id, 'POST');

        return [
            'session_id' => $this->sessionId($data['session_id'] ?? null),
            'websocket_url' => $this->url($data['websocket_url'] ?? null, ['ws', 'wss']),
        ];
    }

    public function closeTalk(string $sessionId, int $channel = 1): void
    {
        $url = $this->endpoint('talk_close', $this->streamId($channel, false));
        $options = $this->gatewayOptions();
        $options['json'] = ['session_id' => $this->sessionId($sessionId)];
        $this->request('POST', $url, $options);
    }

    private function streamId(int $channel, bool $substream): string
    {
        if ($channel < 1 || $channel > 65535) {
            throw new InvalidArgumentException('Channel must be between 1 and 65535.');
        }

        return $channel.($substream ? '02' : '01');
    }

    private function sessionId(mixed $value): string
    {
        if (!is_string($value) || trim($value) === '' || strlen($value) > 256) {
            throw new InvalidArgumentException('Invalid intercom session identifier.');
        }

        return $value;
    }

    private function gateway(string $key): ?string
    {
        return $this->settings['gateway'][$key] ?? null;
    }

    private function origin(): string
    {
        $url = $this->url($this->settings['origin'] ?? null, ['http', 'https']);
        $parts = parse_url($url);
        if (!in_array($parts['path'] ?? '', ['', '/'], true) || isset($parts['query'])) {
            throw new InvalidArgumentException('Camera origin must contain only scheme, host and optional port.');
        }

        return rtrim($url, '/');
    }

    private function url(mixed $value, array $schemes): string
    {
        if (!is_string($value) || !filter_var($value, FILTER_VALIDATE_URL) || str_contains($value, '\\')) {
            throw new InvalidArgumentException('Missing or invalid camera URL.');
        }
        $parts = parse_url($value);
        if (!in_array($parts['scheme'] ?? '', $schemes, true) || empty($parts['host'])
            || isset($parts['user']) || isset($parts['fragment'])) {
            throw new InvalidArgumentException('Unsupported camera URL.');
        }

        return $value;
    }

    private function endpoint(string $operation, string $streamId): string
    {
        $template = $this->gateway($operation);
        if (!$template) {
            throw new InvalidArgumentException('Missing gateway endpoint for '.$operation.'.');
        }

        return $this->url(strtr($template, [
            '{stream}' => $streamId,
            '{channel}' => substr($streamId, 0, -2),
        ]), ['http', 'https']);
    }

    private function gatewayOptions(): array
    {
        $options = ['headers' => ['Accept' => 'application/json']];
        if (($this->gateway('token') ?? '') !== '') {
            $options['headers']['Authorization'] = 'Bearer '.$this->gateway('token');
        }

        return $options;
    }

    private function gatewayJson(string $operation, string $id, string $method = 'GET'): array
    {
        $body = $this->request($method, $this->endpoint($operation, $id), $this->gatewayOptions());
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new RuntimeException('Gateway returned invalid JSON.');
        }

        return $data;
    }

    private function request(string $method, string $url, array $options, int $limit = 65536): string
    {
        $options += [
            'allow_redirects' => false,
            'http_errors' => false,
            'connect_timeout' => 3,
            'timeout' => 12,
            'progress' => static function ($total, $received) use ($limit): void {
                if ($received > $limit || $total > $limit) {
                    throw new RuntimeException('Camera response exceeds the size limit.');
                }
            },
        ];
        try {
            $response = $this->http->request($method, $url, $options);
        } catch (GuzzleException) {
            throw new RuntimeException('Camera connection failed.');
        }
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('Camera request failed (HTTP '.$status.').');
        }
        $body = (string) $response->getBody();
        if (strlen($body) > $limit) {
            throw new RuntimeException('Camera response exceeds the size limit.');
        }

        return $body;
    }
}
