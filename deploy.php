<?php

namespace Deployer;

require 'recipe/laravel.php';

// Config

set('repository', 'git@github.com:therealironduck/undert.git');

add('shared_files', []);
add('shared_dirs', []);
add('writable_dirs', []);

// Hosts

host('62.113.231.148')
    ->set('remote_user', 'web-user')
    ->set('deploy_path', '/var/www/share/undert.jkniest.de');

// MaxCluster
task('mc:login', function () {
    $apiKey = escapeshellarg(getenv('MAXCLUSTER_PAT'));
    run("cluster-control login --pa_token=$apiKey");
})->desc('Login to cluster-control');

task('mc:info', function () {
    run('cluster-control server:info C-6 srv-a');
})->desc('Print server information')->verbose();

task('mc:reload', function () {
    run('cluster-control php:reload C-6 srv-a');
    run('cluster-control supervisor:group:restart C-6 srv-a --group_name=undert');
})->desc('Reload maxcluster services')->verbose();

task('mc:logout', function () {
    run('cluster-control logout');
})->desc('Logout from cluster-control');

// Overrides
desc('build frontend assets');
task('build', function () {
    run('cd {{release_or_current_path}} && bun install --frozen-lockfile');
    run('cd {{release_or_current_path}} && bun run build');
});

desc('Deploys your project');
task('deploy', [
    'deploy:prepare',
    'mc:login',
    'mc:info',
    'deploy:vendors',
    'artisan:storage:link',
    'artisan:optimize',
    'artisan:down',
    'artisan:migrate',
    'build',
    'deploy:publish',
    'artisan:reload',
    'mc:reload',
    'mc:logout',
    'artisan:up',
]);

// Hooks

after('deploy:failed', 'mc:logout');
after('deploy:failed', 'deploy:unlock');
