import { router, usePage } from '@inertiajs/react';
import { LogOut, ShieldAlert } from 'lucide-react';

import { Button } from '@/components/ui/button';

type SharedImpersonation = {
    impersonation?: {
        active: boolean;
        companyId: number;
        companyName: string;
        exitUrl: string;
    } | null;
};

export function ImpersonationBanner() {
    const { impersonation } = usePage<SharedImpersonation>().props;

    if (!impersonation?.active) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center justify-between gap-2 bg-amber-500 px-4 py-2 text-xs font-medium text-amber-950">
            <div className="flex items-center gap-2">
                <ShieldAlert className="size-4 shrink-0" />
                <span>
                    Admin Support Mode: You are viewing <strong>{impersonation.companyName}</strong>&apos;s workspace.
                </span>
            </div>

            <Button
                type="button"
                size="sm"
                variant="secondary"
                className="h-7 gap-1.5 text-xs"
                onClick={() => router.delete(impersonation.exitUrl)}
            >
                <LogOut className="size-3.5" />
                Exit to Admin
            </Button>
        </div>
    );
}