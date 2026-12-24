<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Compiled View Path
    |--------------------------------------------------------------------------
    |
    | Deployments share the storage directory between releases, and Livewire
    | names its compiled pages by their path within the release. Compiled
    | views stay inside the release, so it never renders an older page.
    |
    */

    'compiled' => env('VIEW_COMPILED_PATH', base_path('bootstrap/cache/views')),

];
