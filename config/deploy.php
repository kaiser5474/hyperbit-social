<?php

return [
    /*
    | Run `migrate --force` from deploy:post-pull when new code arrives.
    | Set DEPLOY_AUTO_MIGRATE=false to keep migrations manual.
    */
    'auto_migrate' => env('DEPLOY_AUTO_MIGRATE', true),
];
