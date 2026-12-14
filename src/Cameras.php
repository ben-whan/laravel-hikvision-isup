<?php

declare(strict_types=1);

namespace BenWhan\Camera;

use GuzzleHttp\ClientInterface;
use InvalidArgumentException;

final class Cameras
{
    public function __construct(private array $devices, private ClientInterface $http)
    {
    }

    public function device(string $name): Camera
    {
        if (!isset($this->devices[$name]) || !is_array($this->devices[$name])) {
            throw new InvalidArgumentException('Unknown camera.');
        }

        return new Camera($this->devices[$name], $this->http);
    }
}
