<?php

namespace backend\tests\unit;

use backend\components\auth\PrincipalResolver;
use backend\components\auth\Role;
use PHPUnit\Framework\TestCase;

final class RoleNormalizationTest extends TestCase
{
    public function testLegacyStaffRoleAliasesResolveToTheCanonicalCode(): void
    {
        foreach ([
            'Администратор' => 'admin',
            'Суперадмин' => 'superadmin',
            ' Тьютор ' => 'tutor',
            'Помощник' => 'assistant',
            'АССИСТЕНТ' => 'assistant',
            'assistant' => 'assistant',
        ] as $legacy => $code) {
            self::assertSame($code, Role::normalize($legacy));
            $roles = (new PrincipalResolver())->rolesFor('staff', (object)['role' => $legacy]);
            self::assertContains($code, $roles);
            self::assertContains('staff', $roles);
            self::assertSame(in_array($code, ['admin', 'superadmin'], true), in_array('admin', $roles, true));
        }
        self::assertSame('', Role::normalize(null));
        self::assertSame('unknown', Role::normalize('UNKNOWN'));
    }

    public function testNonStaffPrincipalCannotInheritStaffRoles(): void
    {
        $resolver = new PrincipalResolver();
        foreach (['student', 'parent'] as $type) {
            self::assertSame([$type], $resolver->rolesFor($type, (object)['role' => 'admin']));
        }
    }
}
