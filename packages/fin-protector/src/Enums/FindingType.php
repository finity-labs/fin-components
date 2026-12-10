<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Enums;

/**
 * The mistakes discovery and the registry can record. Never stored, so string-backed.
 */
enum FindingType: string
{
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
}
