<?php

namespace App\Services\Files;

use Carbon\CarbonInterface;

/** One operation in the file center, with its papers in the order of the work. */
final readonly class FileFolder
{
    /** @param  list<FilePaper>  $papers */
    public function __construct(
        public string $kind,
        public string $id,
        public string $title,
        public string $detail,
        public string $project,
        public ?CarbonInterface $date,
        public string $url,
        public array $papers,
    ) {}

    /** @return list<FilePaper> */
    public function files(): array
    {
        return array_values(array_filter($this->papers, fn (FilePaper $paper): bool => $paper->state === FilePaper::FILE));
    }

    public function missing(): int
    {
        return count(array_filter($this->papers, fn (FilePaper $paper): bool => $paper->state === FilePaper::MISSING));
    }

    /**
     * The same operation with only the picked files.
     *
     * @param  list<string>  $keys
     */
    public function only(array $keys): self
    {
        return new self($this->kind, $this->id, $this->title, $this->detail, $this->project, $this->date, $this->url,
            array_values(array_filter($this->papers, fn (FilePaper $paper): bool => $paper->state === FilePaper::FILE && in_array($paper->key, $keys, true))));
    }
}
