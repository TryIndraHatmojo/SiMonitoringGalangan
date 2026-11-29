import { usePage } from '@inertiajs/react';

export function useCan(): (permission: string) => boolean {
    const { permissions } = usePage().props.auth;

    return (permission) => permissions.includes(permission);
}
