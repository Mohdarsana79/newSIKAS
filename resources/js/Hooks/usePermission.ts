import { canAccessFeatureModule } from '@/Utils/featureSearchCatalog';
import type { PageProps, PermissionMatrixData, User } from '@/types';
import { usePage } from '@inertiajs/react';

export type SpecialAbilityKey = 'rkas_review' | 'rkas_approve';

export function resolveCanWrite(
    user: Partial<User> | undefined,
    permissions: Partial<PermissionMatrixData> | undefined,
    moduleKey: string,
): boolean {
    return canAccessFeatureModule(user, permissions, moduleKey, 'write');
}

export function resolveCanRead(
    user: Partial<User> | undefined,
    permissions: Partial<PermissionMatrixData> | undefined,
    moduleKey: string,
): boolean {
    return canAccessFeatureModule(user, permissions, moduleKey, 'read');
}

export function resolveCanAbility(
    user: Partial<User> | undefined,
    permissions: Partial<PermissionMatrixData> | undefined,
    abilityKey: SpecialAbilityKey,
): boolean {
    if (permissions?.abilities && typeof permissions.abilities[abilityKey] === 'boolean') {
        return permissions.abilities[abilityKey];
    }

    return Boolean(user?.is_kepala_sekolah || user?.role === 'kepala_sekolah');
}

export default function usePermission() {
    const { auth } = usePage<PageProps>().props;
    const user = auth?.user;
    const permissions = auth?.permissions;

    return {
        user,
        permissions,
        canWrite: (moduleKey: string) => resolveCanWrite(user, permissions, moduleKey),
        canRead: (moduleKey: string) => resolveCanRead(user, permissions, moduleKey),
        canAbility: (abilityKey: SpecialAbilityKey) => resolveCanAbility(user, permissions, abilityKey),
    };
}
