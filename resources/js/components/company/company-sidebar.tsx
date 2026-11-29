import { Link, usePage } from '@inertiajs/react';
import {
    ClipboardList,
    FileText,
    Fuel,
    LayoutDashboard,
    MapPinned,
    Receipt,
    Settings,
    Shapes,
    Shield,
    ShieldAlert,
    Truck,
    Users,
    Wrench,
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
import { usePermission } from '@/hooks/use-permission';
import type { NavItem } from '@/types';

type PermissionNavItem = NavItem & {
    permission?: string;
};

const navItems: PermissionNavItem[] = [
    { title: 'Overview', href: '/overview', icon: LayoutDashboard, permission: 'overview.view' },
    { title: 'Live Tracking', href: '/live-tracking', icon: MapPinned, permission: 'live_tracking.view' },
    { title: 'Geofencing', href: '/geofences', icon: Shapes, permission: 'geofences.view' },
    { title: 'Vehicles', href: '/vehicles', icon: Truck, permission: 'vehicles.view' },
    { title: 'Company Staff', href: '/drivers', icon: Users, permission: 'staff.view' },
    { title: 'Maintenance', href: '/maintenance', icon: Wrench, permission: 'maintenance.view' },
    { title: 'Fuel', href: '/fuel', icon: Fuel, permission: 'fuel.view' },
    { title: 'Expenses', href: '/expenses', icon: Receipt, permission: 'expenses.view' },
    { title: 'Alarms & Alerts', href: '/alarms', icon: ShieldAlert, permission: 'alarms.view' },
    { title: 'Issues', href: '/issues', icon: ClipboardList },
    { title: 'Reports', href: '/reports', icon: FileText, permission: 'reports.view' },
    { title: 'Settings', href: '/settings', icon: Settings },
    { title: 'Roles', href: '/roles', icon: Shield, permission: 'roles.view' },
    { title: 'System Logs', href: '/system-logs', icon: FileText, permission: 'system_logs.view' },
    { title: 'Driver Scorecard', href: '/drivers-scorecard', icon: FileText, permission: 'scorecards.view' },
];

export function CompanySidebar() {
    const { url } = usePage();
    const { can } = usePermission();

    const visibleNavItems = navItems.filter(
        (item) => !item.permission || can(item.permission),
    );

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/overview" prefetch>
                                <div className="flex aspect-square size-8 items-center justify-center rounded-lg bg-brand-green/15 text-brand-green">
                                    <Truck className="size-4" />
                                </div>
                                <div className="ml-1 grid flex-1 text-left leading-tight">
                                    <span className="truncate text-sm font-semibold">Fleetwize</span>
                                    <span className="truncate text-xs text-sidebar-foreground/60">Company</span>
                                </div>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <SidebarGroup className="px-2 py-0">
                    <SidebarGroupLabel>Fleet</SidebarGroupLabel>
                    <SidebarMenu>
                        {visibleNavItems.map((item) => {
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
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}