<?php

declare(strict_types=1);

namespace EmailMagicLink\Support;

use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Reads every switch of a command, an option that takes no value, as on or off before handle() runs.
 *
 * On a command line a switch is there or it is not. A call from code hands over an array, and
 * Symfony keeps each value of it as it is: `['--dry-run' => '1']`, as a runner builds it from
 * `name=value` pairs, leaves the option as the text '1'. A command that compares it with `true`
 * then takes a dry run for a real one, and one that casts it takes the empty text as not given.
 *
 * So the value is read in initialize(), which Symfony calls after the input is bound and before the
 * command runs, however the command is started: from the command line, with Artisan::call() or with
 * $this->call() from another command. `1`, `true`, `yes` and `on` are on, `0`, `false`, `no` and
 * `off` are off, with blanks around the word ignored and capitals read like small letters. Anything
 * else stops the command before it reads or writes anything, because whoever wrote it meant one of
 * the two and it cannot be guessed which.
 *
 * Only the command's own switches are read, not the ones the console adds to every command.
 *
 * @internal
 */
trait ReadsSwitches
{
    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        $on = ['1', 'true', 'yes', 'on'];
        $off = ['0', 'false', 'no', 'off'];

        foreach ($this->getNativeDefinition()->getOptions() as $option) {
            $value = $input->getOption($option->getName());

            if ($option->acceptValue() || $value === null || is_bool($value)) {
                continue;
            }

            $word = is_scalar($value) ? strtolower(trim((string) $value)) : '';

            $input->setOption($option->getName(), match (true) {
                in_array($word, $on, true) => true,
                in_array($word, $off, true) => false,
                default => throw new InvalidOptionException(sprintf(
                    'The "--%s" option is a switch: it takes %s, %s, %s or %s, or %s, %s, %s or %s.',
                    $option->getName(),
                    ...$on,
                    ...$off,
                )),
            });
        }

        parent::initialize($input, $output);
    }
}
