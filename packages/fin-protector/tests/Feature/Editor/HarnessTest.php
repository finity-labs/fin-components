<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Forms\Components\PermissionsField;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\RoleFormResource;

it('lets a test change the role form\'s field', function (): void {
    RoleFormResource::$configureField = fn (PermissionsField $field): PermissionsField => $field->openGroupsUpTo(1);

    expect(RoleFormResource::$configureField)->not->toBeNull();
});

it('hands the next test the role form\'s field as the fixture builds it, whatever the test before it changed', function (): void {
    expect(RoleFormResource::$configureField)->toBeNull();
})->depends('it lets a test change the role form\'s field');
