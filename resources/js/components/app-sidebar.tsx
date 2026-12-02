import { Link, usePage } from '@inertiajs/react';
import {
    CalendarRange,
    ChartNoAxesCombined,
    ClipboardCheck,
    FolderKanban,
    Layers,
    ListChecks,
    PanelsTopLeft,
    Ship,
    ShieldCheck,
    Users,
    type LucideIcon,
} from 'lucide-react';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCan } from '@/hooks/use-can';
import { dashboard, workspace } from '@/routes';
import { index as projectsIndex } from '@/routes/projects';
import { index as rolesIndex } from '@/routes/roles';
import { index as usersIndex } from '@/routes/users';
import { sections, type Monitoring } from '@/types/monitoring';

type MenuLink = {
    label: string;
    icon: LucideIcon;
    href: string;
    permission: string;
    isActive: boolean;
};

function MenuLinks({ links }: { links: MenuLink[] }) {
    return (
        <SidebarMenu>
            {links.map(({ label, icon: Icon, href, isActive }) => (
                <SidebarMenuItem key={label}>
                    <SidebarMenuButton
                        asChild
                        className="h-auto min-h-8 py-1.5"
                        isActive={isActive}
                        tooltip={label}
                    >
                        <Link href={href}>
                            <Icon />
                            {label}
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            ))}
        </SidebarMenu>
    );
}

export function AppSidebar() {
    const { url, props } = usePage<Monitoring>();
    const { name, project, section, period } = props;
    const can = useCan();
    const isUnder = (path: string) => url.startsWith(path);

    const sectionLink = (
        id: 'ringkasan' | 'builder' | 'wbs' | 'rencana' | 'input' | 'approval',
        icon: LucideIcon,
        permission: string,
    ): MenuLink => ({
        label: sections[id],
        icon,
        permission,
        href: workspace.url(id, {
            query: { project: project?.id, period: period?.id },
        }),
        isActive: id === section && !isUnder(projectsIndex.url()),
    });
    const pageLink = (
        label: string,
        icon: LucideIcon,
        permission: string,
        href: string,
    ): MenuLink => ({
        label,
        icon,
        permission,
        href,
        isActive: isUnder(href),
    });

    const monitoringLinks = [
        sectionLink('ringkasan', ChartNoAxesCombined, 'ringkasan.view'),
        pageLink('Proyek', FolderKanban, 'proyek.manage', projectsIndex.url()),
        sectionLink('builder', PanelsTopLeft, 'form-builder.manage'),
        sectionLink('wbs', Layers, 'wbs.manage'),
        sectionLink('rencana', CalendarRange, 'rencana.manage'),
        sectionLink('input', ListChecks, 'realisasi.manage'),
        sectionLink('approval', ClipboardCheck, 'realisasi.approve'),
    ].filter((link) => can(link.permission));
    const masterLinks = [
        pageLink('Pengguna', Users, 'pengguna.manage', usersIndex.url()),
        pageLink('Peran', ShieldCheck, 'peran.manage', rolesIndex.url()),
    ].filter((link) => can(link.permission));

    return (
        <Sidebar collapsible="icon">
            <SidebarHeader>
                <Link
                    href={dashboard()}
                    aria-label={name}
                    className="flex items-center gap-3 px-2 py-4 font-bold"
                >
                    <Ship
                        aria-hidden="true"
                        className="rounded-md bg-sidebar-primary p-1 text-sidebar-primary-foreground"
                        size={30}
                    />
                    <span className="min-w-0 truncate group-data-[collapsible=icon]:hidden">
                        {name}
                    </span>
                </Link>
            </SidebarHeader>
            <SidebarContent>
                <SidebarGroup>
                    <MenuLinks links={monitoringLinks} />
                </SidebarGroup>
                {masterLinks.length > 0 && (
                    <SidebarGroup>
                        <SidebarGroupLabel>Data Master</SidebarGroupLabel>
                        <MenuLinks links={masterLinks} />
                    </SidebarGroup>
                )}
            </SidebarContent>
            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
