<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use FinityLabs\FinProtector\Enums\RegistrationState;

/**
 * What a run of the generator does to bring its policies into force: the
 * calls in the provider it writes, that provider's entry in the provider
 * list, and which models still wait afterwards. A dry run prints the plan
 * and a real run applies it, so the two cannot differ.
 */
final class RegistrationPlan
{
    /**
     * Said of a model whose class PHP does not find until the class map is
     * built again.
     */
    public const WAITS_FOR_CLASS_MAP = 'the class map is authoritative: run composer dump-autoload';

    /**
     * Said of a model whose call is in a provider the cached config does
     * not list.
     */
    public const WAITS_FOR_CONFIG = 'the config is cached: run php artisan config:cache';

    /**
     * The entry's reason in an app that has no provider list.
     */
    public const NO_LIST = 'there is no bootstrap/providers.php';

    /**
     * @param  list<Registration>  $registrations  one per model that needs a call, in the plans' order
     * @param  string|null  $providerClass  the provider the calls go to; null where the app's namespace is not known
     * @param  string|null  $providerFile  absolute; null where the app's namespace is not known
     * @param  bool  $providerExists  whether the provider's file is there
     * @param  string|null  $providerSource  the file's content the plan was made from; null where the file is not there or was not read
     * @param  string|null  $providerResult  the content to write; null where nothing is written to the provider
     * @param  string|null  $listFile  absolute; null where the app has no provider list
     * @param  RegistrationState|null  $entry  how the provider's entry stands: due, there, or blocked; null where no call needs it
     * @param  string|null  $entryReason  for a blocked entry: why it cannot be written
     * @param  string|null  $listSource  the list's content the plan was made from; null where the list was not read
     * @param  string|null  $listResult  the content to write; null where nothing is written to the list
     * @param  array<string, list<string>>  $waiting  model => the phrases that say what it waits for, in the order they are said
     * @param  list<string>  $unread  the app models whose policy sits at its target and that the host's own policy guess could not be asked about
     * @param  list<string>  $asides  notes for a run that asks for more detail
     * @param  array<string, list<string>>  $asidesByModel  model => the notes that are about it, each on one line, under the model's name as the policy plan spells it: a model's own line prints them for a run that asks for more
     */
    public function __construct(
        public readonly array $registrations = [],
        public readonly ?string $providerClass = null,
        public readonly ?string $providerFile = null,
        public readonly bool $providerExists = false,
        public readonly ?string $providerSource = null,
        public readonly ?string $providerResult = null,
        public readonly ?string $listFile = null,
        public readonly ?RegistrationState $entry = null,
        public readonly ?string $entryReason = null,
        public readonly ?string $listSource = null,
        public readonly ?string $listResult = null,
        public readonly array $waiting = [],
        public readonly array $unread = [],
        public readonly array $asides = [],
        public readonly array $asidesByModel = [],
    ) {}

    /**
     * Whether applying the plan writes a file: the provider, the list, or
     * both.
     */
    public function writes(): bool
    {
        return $this->providerResult !== null || $this->listResult !== null;
    }

    /**
     * The line of a model, found without regard to case and to a leading
     * backslash, or null where the model needs no call.
     */
    public function of(string $model): ?Registration
    {
        $wanted = strtolower(ltrim($model, '\\'));

        foreach ($this->registrations as $line) {
            if (strtolower(ltrim($line->model, '\\')) === $wanted) {
                return $line;
            }
        }

        return null;
    }

    /**
     * The notes about one model, for a run that asks for more detail. The
     * model is found without regard to case and to a leading backslash.
     *
     * @return list<string>
     */
    public function asidesOf(string $model): array
    {
        $wanted = strtolower(ltrim($model, '\\'));

        foreach ($this->asidesByModel as $named => $asides) {
            if (strtolower(ltrim((string) $named, '\\')) === $wanted) {
                return $asides;
            }
        }

        return [];
    }

    /**
     * Whether this run brings the model's policy into force: its call is
     * due and the provider is listed or gets listed, or its call is there
     * and this run lists the provider. Not where the call or the entry is
     * blocked, and not where both are there already.
     */
    public function bringsIntoForce(string $model): bool
    {
        $line = $this->of($model);

        if ($line === null) {
            return false;
        }

        if ($line->state === RegistrationState::Due) {
            return $this->entry === RegistrationState::Due || $this->entry === RegistrationState::There;
        }

        return $line->state === RegistrationState::There && $this->entry === RegistrationState::Due;
    }

    /**
     * Whether the entry is blocked because the app has no provider list:
     * the entry then goes to the providers list of the app's config, by
     * hand.
     */
    public function noList(): bool
    {
        return $this->entry === RegistrationState::Blocked && $this->entryReason === self::NO_LIST;
    }

    /**
     * A copy of the plan with the named fields changed.
     */
    public function with(mixed ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}
