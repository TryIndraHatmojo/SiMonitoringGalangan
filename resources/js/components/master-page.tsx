import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';

export function MasterPage({
    title,
    action,
    children,
}: {
    title: string;
    action?: ReactNode;
    children: ReactNode;
}) {
    return (
        <main className="monitoring min-h-full bg-background px-4 py-8 text-foreground md:px-8">
            <Head title={title} />
            <div className="mx-auto grid max-w-6xl gap-4">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-3xl font-bold tracking-tight">
                        {title}
                    </h1>
                    {action}
                </header>
                {children}
            </div>
        </main>
    );
}
