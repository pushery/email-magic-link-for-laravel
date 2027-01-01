<?php

declare(strict_types=1);

namespace EmailMagicLink\Console\Commands;

use EmailMagicLink\Support\ReadsSwitches;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Publishes the configuration (and optionally the views) and prints the next steps.
 *
 * The migration is loaded automatically, so a fresh app works without publishing
 * anything; this command is a convenience for customizing the config or views.
 */
#[AsCommand(name: 'email-magic-link:install')]
final class InstallCommand extends Command
{
    use ReadsSwitches;

    protected $signature = 'email-magic-link:install
        {--force : Overwrite existing published files}
        {--views : Also publish the Blade views for customizing}';

    protected $description = 'Publish the configuration and print the setup steps.';

    public function handle(): int
    {
        $force = (bool) $this->option('force');

        // vendor:publish skips a file that exists unless it is forced, and says so on a line this
        // command does not show. So the existing file is looked at here: after an upgrade, the
        // published config is the one that lacks the new keys, and "Published" would tell the
        // operator the opposite.
        if (! $force && is_file(config_path('email-magic-link.php'))) {
            $this->warn('config/email-magic-link.php already exists and was kept. Pass --force to overwrite it,');
            $this->warn('or run php artisan email-magic-link:doctor to see which keys it is missing.');
        } else {
            $this->callSilently('vendor:publish', [
                '--tag' => 'email-magic-link-config',
                '--force' => $force,
            ]);
            $this->info('Published config/email-magic-link.php');
        }

        if ($this->option('views')) {
            $existed = is_dir(resource_path('views/vendor/email-magic-link'));

            $this->callSilently('vendor:publish', [
                '--tag' => 'email-magic-link-views',
                '--force' => $force,
            ]);
            if ($existed && ! $force) {
                $this->info('Published the views to resources/views/vendor/email-magic-link; the ones already there were kept');
            } else {
                $this->info('Published the views to resources/views/vendor/email-magic-link');
            }
        }

        $this->newLine();
        $this->info('Email Magic Link is ready. Next steps:');
        $this->newLine();
        $this->line('  1. Create the token table by running your migrations:');
        $this->line('       php artisan migrate');
        $this->newLine();
        $this->line('  2. Run a queue worker. The magic-link email is queued, so it is');
        $this->line('     only delivered once a worker processes the job:');
        $this->line('       php artisan queue:work');
        $this->line('     (or set QUEUE_CONNECTION=sync in .env to send mail synchronously');
        $this->line('     during local development).');
        $this->newLine();
        $this->line("  3. Point your sign-in link at route('email-magic-link.request.form').");
        $this->newLine();
        $this->line('  4. Schedule the purge. Every request writes a token row, and spent and');
        $this->line('     expired ones stay until the purge deletes them. Either set');
        $this->line("     'prune' => ['schedule' => true] in config/email-magic-link.php,");
        $this->line('     or schedule php artisan email-magic-link:purge yourself.');
        $this->newLine();
        $this->line('  5. Later, after upgrading the package, check what your published config');
        $this->line('     does not know about yet:');
        $this->line('       php artisan email-magic-link:doctor');
        $this->newLine();
        $this->line('The migrations are loaded automatically. To keep the tables in migrations of');
        $this->line('your own, copy the files from');
        $this->line('  vendor/pushery/email-magic-link-for-laravel/database/migrations');
        $this->line('into database/migrations under their own names. Once such a copy exists the');
        $this->line('bundled files are no longer loaded, so nothing runs twice. If you rename the');
        $this->line('copy, call EmailMagicLinkServiceProvider::ignoreMigrations(tablesExist: true)');
        $this->line('in a service provider, so a scheduled purge keeps running.');

        return self::SUCCESS;
    }
}
