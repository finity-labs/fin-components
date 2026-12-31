<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Enums;

/**
 * Everything the check can find, by name. A host's config and the JSON carry
 * the names, so a name never changes. This is the one place that says what
 * level a type has, and every other class names the case. Never stored, so
 * string-backed.
 */
enum CheckType: string
{
    // Errors.
    case SameKey = 'same-key';
    case CaseOnly = 'case-only';
    case AbilityName = 'ability-name';
    case NoPolicy = 'no-policy';
    case NoMethod = 'no-method';
    case PolicyMethodNotPublic = 'policy-method-not-public';
    case PolicyNotInForce = 'policy-not-in-force';
    case PolicyClassGone = 'policy-class-gone';
    case PolicyNotMade = 'policy-not-made';

    // Warnings: the registry's fifteen mistakes first, under the names FindingType gives them.
    case UnknownArgument = 'unknown-argument';
    case RepeatedAttribute = 'repeated-attribute';
    case UnreadableAttribute = 'unreadable-attribute';
    case MethodNotCallable = 'method-not-callable';
    case MethodFailed = 'method-failed';
    case InvalidValue = 'invalid-value';
    case UnknownAbility = 'unknown-ability';
    case IneffectiveField = 'ineffective-field';
    case MisplacedDeclaration = 'misplaced-declaration';
    case ModelNotFound = 'model-not-found';
    case ClassFailed = 'class-failed';
    case PluginFailed = 'plugin-failed';
    case UnmatchedConfigEntry = 'unmatched-config-entry';
    case UnsafeKey = 'unsafe-key';
    case ResolverFailed = 'resolver-failed';
    case StaleKey = 'stale-key';
    case AnswersYes = 'answers-yes';
    case NoRow = 'no-row';
    case RowInAnotherSpelling = 'row-in-another-spelling';
    case CallOutranked = 'call-outranked';
    case NotChecked = 'not-checked';
    case NoSuperAdminRole = 'no-super-admin-role';
    case NoSuperAdmin = 'no-super-admin';
    case SuperAdminWithTeams = 'super-admin-with-teams';
    case NotEnforced = 'not-enforced';
    case TraitNotCalled = 'trait-not-called';
    case MisplacedTrait = 'misplaced-trait';
    case NoBox = 'no-box';
    case OpenInCluster = 'open-in-cluster';
    case PanelUnheld = 'panel-unheld';
    case UsersRefused = 'users-refused';
    case NoFilamentUser = 'no-filament-user';
    case UserModelNotRead = 'user-model-not-read';
    case PanelClosed = 'panel-closed';
    case UnmatchedAcceptEntry = 'unmatched-accept-entry';
    case InvalidAcceptEntry = 'invalid-accept-entry';

    // Notes.
    case CustomRule = 'custom-rule';
    case OwnCheck = 'own-check';
    case UndeclaredRow = 'undeclared-row';
    case UnheldKey = 'unheld-key';
    case UnusedPolicyFile = 'unused-policy-file';
    case PanelOpen = 'panel-open';

    /**
     * The type of a mistake the registry recorded.
     */
    public static function fromFinding(FindingType $type): self
    {
        return self::from($type->value);
    }

    /**
     * The type of a permission claimed twice.
     */
    public static function fromCollision(CollisionType $type): self
    {
        return self::from($type->value);
    }

    public function level(): CheckLevel
    {
        return match ($this) {
            self::SameKey,
            self::CaseOnly,
            self::AbilityName,
            self::NoPolicy,
            self::NoMethod,
            self::PolicyMethodNotPublic,
            self::PolicyNotInForce,
            self::PolicyClassGone,
            self::PolicyNotMade => CheckLevel::Error,

            self::CustomRule,
            self::OwnCheck,
            self::UndeclaredRow,
            self::UnheldKey,
            self::UnusedPolicyFile,
            self::PanelOpen => CheckLevel::Note,

            default => CheckLevel::Warning,
        };
    }

    /**
     * Whether an entry of the accept list can name the type. A note fails
     * nothing, so there is nothing to accept, and what is wrong with the
     * list itself is settled in the list.
     */
    public function canBeAccepted(): bool
    {
        return match ($this) {
            self::UnmatchedAcceptEntry, self::InvalidAcceptEntry => false,
            default => $this->level() !== CheckLevel::Note,
        };
    }

    /**
     * Whether only a reading of the permission rows, or of the roles beside
     * them, can find the type. Where the rows were not read, its absence says
     * nothing.
     */
    public function needsRows(): bool
    {
        return match ($this) {
            self::NoRow, self::RowInAnotherSpelling, self::NoSuperAdminRole, self::NoSuperAdmin, self::UndeclaredRow, self::UnheldKey, self::PanelUnheld, self::UsersRefused => true,
            default => false,
        };
    }
}
