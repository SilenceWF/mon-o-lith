<?php

namespace App\Packs;

/**
 * One optional file of a company pack that belongs to a module (e.g. rooms.yaml).
 * The loader parses it, asks the section to validate it, and installs it idempotently.
 */
interface PackSection
{
    /** File name inside the pack, e.g. "rooms.yaml". */
    public function file(): string;

    /**
     * @param  array  $data  the parsed YAML
     * @param  array  $context  keys: 'departments' => string[] (department keys defined by the pack or already present)
     * @return string[] problems, as readable sentences
     */
    public function validate(array $data, array $context = []): array;

    /** Create or update records. Returns a summary of counts, e.g. ['rooms' => 3]. */
    public function install(array $data): array;
}
