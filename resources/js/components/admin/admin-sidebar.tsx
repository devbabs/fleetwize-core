import { Link, usePage } from '@inertiajs/react';
import {
    BellRing,
    Building2,
    Globe,
    LayoutDashboard,
    ScrollText,
    ShieldCheck,
    Truck,
    Users,
    Cpu,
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
import type { NavItem } from '@/types';

const navGroups: { label: string; items: NavItem[] }[] = [
    {
        label: 'Platform',
        items: [
            { title: 'Dashboard', href: '/admin/dashboard', icon: LayoutDashboard },
            { title: 'Global Live Map', href: '/admin/live-map', icon: Globe },
        ],
    },
    {
        label: 'Tenants & Fleet',
        items: [
            { title: 'Companies', href: '/admin/companies', icon: Building2 },
            { title: 'All Vehicles', href: '/admin/vehicles', icon: Truck },
            { title: 'Active Alarms', href: '/admin/alarms', icon: BellRing },
            { title: 'Agents', href: '/admin/agents', icon: Users },
            { title: 'Tracker Inventory', href: '/admin/trackers', icon: Cpu },
        ],
    },
    {
        label: 'Governance',
        items: [
            { title: 'Audit Logs', href: '/admin/audit-logs', icon: ScrollText },
        ],
    },
];

export function AdminSidebar() {
    const { url } = usePage();

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/admin/dashboard" prefetch>
                                <div className="flex aspect-square size-8 items-center justify-center rounded-lg bg-brand-green/15 text-brand-green">
                                    <ShieldCheck className="size-4" />
                                </div>
                                <div className="ml-1 grid flex-1 text-left leading-tight">
                                    <span className="truncate text-sm font-semibold">Fleetwize</span>
                                    <span className="truncate text-xs text-sidebar-foreground/60">Admin</span>
                                </div>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                {navGroups.map((group) => (
                    <SidebarGroup key={group.label} className="px-2 py-1">
                        <SidebarGroupLabel>{group.label}</SidebarGroupLabel>
                        <SidebarMenu>
                            {group.items.map((item) => {
                                const isActive = url === item.href || url.startsWith(`${String(item.href)}/`);

                                return (
                                    <SidebarMenuItem key={item.title}>
                                        <SidebarMenuButton
                                            asChild
                                            isActive={isActive}
                                            tooltip={{ children: item.title }}
                                            className="data-[active=true]:border-l-2 data-[active=true]:border-sidebar-primary data-[active=true]:bg-sidebar-primary/15 data-[active=true]:text-sidebar-primary"
                                        >
                                            <Link href={item.href} prefetch>
                                                {item.icon && <item.icon />}
                                                <span>{item.title}</span>
                                            </Link>
                                        </SidebarMenuButton>
                                    </SidebarMenuItem>
                                );
                            })}
                        </SidebarMenu>
                    </SidebarGroup>
                ))}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}