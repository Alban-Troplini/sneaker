import { Link, usePage } from '@inertiajs/react';
import { House, LayoutGrid, Users } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard, home, start } from '@/routes';
import { index as usersIndex } from '@/routes/users';
import type { NavItem, Permission } from '@/types';

const startItem: NavItem = {
    title: 'Inizio',
    href: start(),
    icon: House,
};

/** Nasconde le voci non permesse; il blocco vero sta nelle rotte. */
const managementItems: (NavItem & { permission: Permission })[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
        permission: 'reports.all',
    },
    {
        title: 'Utenti',
        href: usersIndex(),
        icon: Users,
        permission: 'settings.manage',
    },
];

export function AppSidebar() {
    const { auth } = usePage().props;
    const permissions = auth.user.permissions;
    const allowed = managementItems.filter((item) =>
        permissions.includes(item.permission),
    );
    const items = permissions.includes('reports.all')
        ? allowed
        : [startItem, ...allowed];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={home()}>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
