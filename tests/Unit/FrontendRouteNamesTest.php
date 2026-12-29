<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

uses(TestCase::class);

// Ziggy resolves names in the browser, so a wrong one only breaks the page that renders it.
it('only calls route names that exist from the front end', function () {
    $missing = [];

    foreach (File::allFiles(resource_path('js')) as $file) {
        if (! in_array($file->getExtension(), ['ts', 'tsx'], true) || str_contains($file->getFilename(), '.test.')
            // Never imported: self-delete was removed (routes/settings.php).
            || $file->getFilename() === 'delete-user.tsx') {
            continue;
        }

        preg_match_all('/\broute\(\s*[\'"]([\w.\-]+)[\'"]/', $file->getContents(), $matches);

        foreach ($matches[1] as $name) {
            if (! Route::has($name)) {
                $missing[] = $file->getRelativePathname().': '.$name;
            }
        }
    }

    expect($missing)->toBe([]);
});
