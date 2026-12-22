<?php

namespace App\Services\Files;

/**
 * One paper of an operation in the file center: a file kept in the program, a form the program prints, or a paper that
 * should be there and is not.
 */
final readonly class FilePaper
{
    public const FILE = 'file';

    public const FORM = 'form';

    public const MISSING = 'missing';

    private function __construct(
        /** The paper's place in the operation, from 1. */
        public int $step,
        public string $state,
        public string $label,
        /** Where it opens in the program; empty for a missing paper. */
        public string $url = '',
        /** Tells the file apart from the operation's others, to pick it for a download. */
        public string $key = '',
        public string $name = '',
        /** Its place on the private disk; never shown. */
        public string $path = '',
    ) {}

    public static function file(int $step, string $label, string $url, string $key, string $name, string $path): self
    {
        return new self($step, self::FILE, $label, $url, $key, $name, $path);
    }

    public static function form(int $step, string $label, string $url): self
    {
        return new self($step, self::FORM, $label, $url);
    }

    public static function missing(int $step, string $label): self
    {
        return new self($step, self::MISSING, $label);
    }
}
