<?php

use Illuminate\Support\Facades\File;

/*
 * Blade compiles only {{ }} inside a component's attributes (<x-...>, <flux:...>): a directive there, such as @js(...),
 * reaches the browser as plain text, and the click or change it is in does nothing, without any error (finance
 * report of 2026-12-14: the projects' delete, stop and reactivate buttons, the payroll's project choice, the report
 * favourites and the donor report's notes). Inside a component, {{ \Illuminate\Support\Js::from(...) }} is the way.
 */
it('has no Blade directive inside a component tag\'s attributes', function () {
    $found = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        if (! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }

        preg_match_all('/<(?:x-|flux:)[^>]*?@(?:js|json|lang|choice)\(/s', $file->getContents(), $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[0] as [$tag, $offset]) {
            $found[] = $file->getRelativePathname().':'.(substr_count(substr($file->getContents(), 0, $offset), "\n") + 1);
        }
    }

    expect($found)->toBe([]);
});
