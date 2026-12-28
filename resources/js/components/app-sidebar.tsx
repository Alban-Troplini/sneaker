import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    ClipboardList,
    Diff,
    FolderTree,
    House,
    LayoutGrid,
    PackagePlus,
    Ruler,
    ScanLine,
    Shirt,
    Tag,
    Truck,
    Users,
} from 'lucide-react';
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
import { index as adjustmentsIndex } from '@/routes/adjustments';
import { index as articlesIndex } from '@/routes/articles';
import { index as brandsIndex } from '@/routes/brands';
import { index as categoriesIndex } from '@/routes/categories';
import { index as productsIndex } from '@/routes/products';
import { index as receiptsIndex } from '@/routes/receipts';
import { index as sizeSystemsIndex } from '@/routes/size-systems';
import { index as stockCountsIndex } from '@/routes/stock-counts';
import { index as suppliersIndex } from '@/routes/suppliers';
import { index as transfersIndex } from '@/routes/transfers';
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
        title: 'Cerca articolo',
        href: articlesIndex(),
        icon: ScanLine,
        permission: 'stock.view',
    },
    {
        title: 'Trasferimenti',
        href: transfersIndex(),
        icon: ArrowLeftRight,
        permission: 'stock.transfer',
    },
    {
        title: 'Prodotti',
        href: productsIndex(),
        icon: Shirt,
        permission: 'catalog.manage',
    },
    {
        title: 'Categorie',
        href: categoriesIndex(),
        icon: FolderTree,
        permission: 'catalog.manage',
    },
    {
        title: 'Marche',
        href: brandsIndex(),
        icon: Tag,
        permission: 'catalog.manage',
    },
    {
        title: 'Taglie',
        href: sizeSystemsIndex(),
        icon: Ruler,
        permission: 'catalog.manage',
    },
    {
        title: 'Fornitori',
        href: suppliersIndex(),
        icon: Truck,
        permission: 'costs.view',
    },
    {
        title: 'Carichi',
        href: receiptsIndex(),
        icon: PackagePlus,
        permission: 'goods.receive',
    },
    {
        title: 'Rettifiche',
        href: adjustmentsIndex(),
        icon: Diff,
        permission: 'stock.adjust',
    },
    {
        title: 'Inventari',
        href: stockCountsIndex(),
        icon: ClipboardList,
        permission: 'stock.adjust',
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
