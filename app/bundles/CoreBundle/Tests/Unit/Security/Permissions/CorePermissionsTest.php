<?php

declare(strict_types=1);

namespace Mautic\CoreBundle\Tests\Unit\Security\Permissions;

use Mautic\ApiBundle\Security\Permissions\ApiPermissions;
use Mautic\AssetBundle\Security\Permissions\AssetPermissions;
use Mautic\CampaignBundle\Security\Permissions\CampaignPermissions;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\AbstractPermissions;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use Mautic\UserBundle\Entity\UserRepository;
use MauticPlugin\MauticFocusBundle\Security\Permissions\FocusPermissions;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Contracts\Translation\TranslatorInterface;

class CorePermissionsTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var MockObject|UserHelper
     */
    private MockObject $userHelper;

    private CorePermissions $corePermissions;

    /**
     * @var MockObject|TranslatorInterface
     */
    private MockObject $translator;

    /**
     * @var MockObject|CoreParametersHelper
     */
    private MockObject $coreParametersHelper;

    /**
     * @var MockObject|UserRepository
     */
    private MockObject $userRepository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->userHelper           = $this->createMock(UserHelper::class);
        $this->translator           = $this->createMock(TranslatorInterface::class);
        $this->coreParametersHelper = $this->createMock(CoreParametersHelper::class);
        $this->userRepository       = $this->createMock(UserRepository::class);
        $this->corePermissions      = new CorePermissions(
            $this->userHelper,
            $this->translator,
            $this->coreParametersHelper,
            [
                $this->mockBundleArray(ApiPermissions::class),
                $this->mockBundleArray(AssetPermissions::class),
                $this->mockBundleArray(CampaignPermissions::class),
            ],
            [
                $this->mockBundleArray(FocusPermissions::class),
            ],
            $this->userRepository
        );
    }

    public function testSettingPermissionObject(): void
    {
        $this->coreParametersHelper->method('all')
            ->willReturn(['parameter_a' => 'value_a']);

        $assetPermissions = new AssetPermissions($this->coreParametersHelper);
        $this->corePermissions->setPermissionObject($assetPermissions);
        $permissionObjects = $this->corePermissions->getPermissionObjects();

        // Even though the AssetPermissions object was set upfront there are
        // still 4 objects available.
        // The other three were instantiated to keep BC.
        $this->assertCount(4, $permissionObjects);

        $this->assertSame($assetPermissions, $this->corePermissions->getPermissionObject('asset'));
        $this->assertSame($assetPermissions, $this->corePermissions->getPermissionObject(AssetPermissions::class));
        $this->assertSame($permissionObjects['campaign'], $this->corePermissions->getPermissionObject(CampaignPermissions::class));
    }

    public function testHasEntityAccessAllowsSameRoleOwner(): void
    {
        $corePermissions = $this->createCorePermissions();
        $role            = $this->createRole(3);
        $currentUser     = $this->createUser(10, $role, ['lead' => ['leads' => 2048]]);
        $ownerUser       = $this->createUser(20, $role);

        $corePermissions->setPermissionObject($this->createLeadPermissions());
        $this->userHelper->method('getUser')->willReturn($currentUser);
        $this->userRepository->expects($this->once())
            ->method('find')
            ->with(20)
            ->willReturn($ownerUser);

        $this->assertTrue($corePermissions->hasEntityAccess('lead:leads:viewown', 'lead:leads:viewother', 20));
    }

    public function testHasEntityAccessDeniesDifferentRoleOwner(): void
    {
        $corePermissions = $this->createCorePermissions();
        $currentUser     = $this->createUser(10, $this->createRole(3), ['lead' => ['leads' => 2048]]);
        $ownerUser       = $this->createUser(20, $this->createRole(4));

        $corePermissions->setPermissionObject($this->createLeadPermissions());
        $this->userHelper->method('getUser')->willReturn($currentUser);
        $this->userRepository->expects($this->once())
            ->method('find')
            ->with(20)
            ->willReturn($ownerUser);

        $this->assertFalse($corePermissions->hasEntityAccess('lead:leads:viewown', 'lead:leads:viewother', 20));
    }

    public function testHasEntityAccessUsesOwnerObjectForSameRoleCheck(): void
    {
        $corePermissions = $this->createCorePermissions();
        $role            = $this->createRole(3);
        $currentUser     = $this->createUser(10, $role, ['lead' => ['leads' => 2048]]);
        $ownerUser       = $this->createUser(20, $role);

        $corePermissions->setPermissionObject($this->createLeadPermissions());
        $this->userHelper->method('getUser')->willReturn($currentUser);
        $this->userRepository->expects($this->never())->method('find');

        $this->assertTrue($corePermissions->hasEntityAccess('lead:leads:viewown', 'lead:leads:viewother', $ownerUser));
    }

    public function testSameRolePermissionsAddRequiredPermissions(): void
    {
        $permissions = [
            'leads' => [
                'deletesamerole',
                'publishsamerole',
            ],
        ];

        $this->createLeadPermissions()->analyzePermissions($permissions, []);

        $this->assertContains('editsamerole', $permissions['leads']);
        $this->assertContains('viewsamerole', $permissions['leads']);
        $this->assertContains('viewown', $permissions['leads']);
    }

    private function mockBundleArray(string $permissionClass): array
    {
        return ['permissionClasses' => [$permissionClass => $permissionClass]];
    }

    private function createCorePermissions(): CorePermissions
    {
        return new CorePermissions(
            $this->userHelper,
            $this->translator,
            $this->coreParametersHelper,
            [],
            [],
            $this->userRepository
        );
    }

    private function createLeadPermissions(): AbstractPermissions
    {
        $permissions = new class([]) extends AbstractPermissions {
            public function definePermissions(): void
            {
                $this->addExtendedPermissions('leads');
            }

            public function getName(): string
            {
                return 'lead';
            }
        };
        $permissions->definePermissions();

        return $permissions;
    }

    /**
     * @param array<string, array<string, int>> $activePermissions
     */
    private function createUser(int $id, Role $role, array $activePermissions = []): User
    {
        $user = new User();
        $this->setEntityId($user, $id);
        $user->setRole($role);
        $user->setActivePermissions($activePermissions);

        return $user;
    }

    private function createRole(int $id): Role
    {
        $role = new Role();
        $this->setEntityId($role, $id);

        return $role;
    }

    private function setEntityId(object $entity, int $id): void
    {
        $reflection = new \ReflectionObject($entity);
        do {
            if ($reflection->hasProperty('id')) {
                $property = $reflection->getProperty('id');
                $property->setValue($entity, $id);

                return;
            }
        } while ($reflection = $reflection->getParentClass());

        $this->fail(sprintf('Entity %s has no id property.', $entity::class));
    }
}
