<?php

namespace App\Services\Assets;

use RuntimeException;

/** Taking or returning did not work; the messages are written for the person who tried. */
class AssetException extends RuntimeException
{
    /** @param  string[]  $messages */
    public function __construct(public array $messages)
    {
        parent::__construct($messages[0] ?? 'Equipment error');
    }

    public static function of(string $key, array $params = []): self
    {
        return new self([__($key, $params)]);
    }
}
