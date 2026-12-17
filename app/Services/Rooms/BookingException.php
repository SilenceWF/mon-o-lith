<?php

namespace App\Services\Rooms;

use RuntimeException;

/** A booking could not be made or changed; the messages are written for the person who tried. */
class BookingException extends RuntimeException
{
    /**
     * @param  string[]  $messages
     * @param  array<int, array{start: string, end: string}>  $conflicts  the clashing slots (never titles or names)
     */
    public function __construct(public array $messages, public array $conflicts = [])
    {
        parent::__construct($messages[0] ?? 'Booking error');
    }

    public static function of(string $key, array $params = []): self
    {
        return new self([__($key, $params)]);
    }
}
