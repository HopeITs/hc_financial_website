<?php

namespace App\Livewire\Concerns;

use Illuminate\Validation\ValidationException;

/**
 * Checks the files chosen in a field that takes several. The field adds each new choice to its list, so a refused file
 * would stay there and block every file chosen after it: a refused choice is emptied, and its message stays.
 */
trait ValidatesChosenFiles
{
    /**
     * @param  array<string, list<string>>  $rules
     * @param  array<string, string>  $messages
     *
     * @throws ValidationException
     */
    protected function validateChosenFiles(string $property, array $rules, array $messages): void
    {
        try {
            $this->validate($rules, $messages);
        } catch (ValidationException $refused) {
            $this->{$property} = [];

            throw $refused;
        }
    }
}
