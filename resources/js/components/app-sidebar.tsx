import { t } from '@/lib/i18n';
import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    BadgePercent,
    ChartNoAxesColumn,
    ClipboardList,
    Diff,
    FileCheck,
    FileText,
    FolderTree,
    LayoutGrid,
    MonitorSmartphone,
    PackageMinus,
    PackagePlus,
    Printer,
    ReceiptText,
    Ruler,
    ScanLine,
    Settings,
    Shirt,
    ShoppingBag,
    Star,
    Tag,
    Tags,
    Truck,
    Undo2,
    Users,
    Wallet,
    Warehouse,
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
import { dashboard, home } from '@/routes';
import { index as adjustmentsIndex } from '@/routes/adjustments';
import { index as articlesIndex } from '@/routes/articles';
import { index as brandsIndex } from '@/routes/brands';
import { index as categoriesIndex } from '@/routes/categories';
import { index as closingsIndex } from '@/routes/closings';
import { index as invoicesIndex } from '@/routes/invoices';
import { create as labelsCreate } from '@/routes/labels';
import { index as lowStockIndex } from '@/routes/low-stock';
import { index as printersIndex } from '@/routes/printers';
import { index as printsIndex } from '@/routes/prints';
import { index as productsIndex } from '@/routes/products';
import { index as promotionsIndex } from '@/routes/promotions';
import { index as ratingsIndex } from '@/routes/ratings';
import { index as receiptsIndex } from '@/routes/receipts';
import { index as registersIndex } from '@/routes/registers';
import { index as reportsIndex } from '@/routes/reports';
import { index as returnsIndex } from '@/routes/returns';
import { index as salesIndex } from '@/routes/sales';
import { edit as shopSettingsEdit } from '@/routes/shop-settings';
import { index as sizeSystemsIndex } from '@/routes/size-systems';
import { index as stockCountsIndex } from '@/routes/stock-counts';
import { index as suppliersIndex } from '@/routes/suppliers';
import { show as tillShow } from '@/routes/till';
import { index as transfersIndex } from '@/routes/transfers';
import { index as usersIndex } from '@/routes/users';
import type { NavGroup, NavItem, Permission } from '@/types';

type AppNavItem = NavItem & { permission: Permission };
type AppNavEntry = AppNavItem | NavGroup<AppNavItem>;

/**
 * Il menu, diviso in categorie. Una pagina nuova va in una di queste, non fuori.
 * Qui si nascondono le voci non permesse; il blocco vero sta nelle rotte.
 */
const menu: AppNavEntry[] = [
    {
        title: t('Dashboard'),
        href: dashboard(),
        icon: LayoutGrid,
        permission: 'reports.all',
    },
    {
        title: t('Cassa'),
        icon: ShoppingBag,
        items: [
            {
                title: t('Cassa'),
                href: tillShow(),
                icon: ShoppingBag,
                permission: 'sales.create',
            },
            {
                title: t('Vendite'),
                href: salesIndex(),
                icon: ReceiptText,
                permission: 'sales.create',
            },
            {
                title: t('Resi'),
                href: returnsIndex(),
                icon: Undo2,
                permission: 'returns.create',
            },
            {
                title: t('Report'),
                href: reportsIndex(),
                icon: ChartNoAxesColumn,
                permission: 'sales.create',
            },
            {
                title: t('Fatture'),
                href: invoicesIndex(),
                icon: FileText,
                permission: 'reports.all',
            },
            {
                title: t('Chiusure'),
                href: closingsIndex(),
                icon: Wallet,
                permission: 'reports.all',
            },
        ],
    },
    {
        title: t('Magazzino'),
        icon: Warehouse,
        items: [
            {
                title: t('Cerca articolo'),
                href: articlesIndex(),
                icon: ScanLine,
                permission: 'stock.view',
            },
            {
                title: t('Sotto scorta'),
                href: lowStockIndex(),
                icon: PackageMinus,
                permission: 'reports.all',
            },
            {
                title: t('Trasferimenti'),
                href: transfersIndex(),
                icon: ArrowLeftRight,
                permission: 'stock.transfer',
            },
            {
                title: t('Carichi'),
                href: receiptsIndex(),
                icon: PackagePlus,
                permission: 'goods.receive',
            },
            {
                title: t('Rettifiche'),
                href: adjustmentsIndex(),
                icon: Diff,
                permission: 'stock.adjust',
            },
            {
                title: t('Inventari'),
                href: stockCountsIndex(),
                icon: ClipboardList,
                permission: 'stock.adjust',
            },
        ],
    },
    {
        title: t('Catalogo'),
        icon: Shirt,
        items: [
            {
                title: t('Prodotti'),
                href: productsIndex(),
                icon: Shirt,
                permission: 'catalog.manage',
            },
            {
                title: t('Promozioni'),
                href: promotionsIndex(),
                icon: BadgePercent,
                permission: 'catalog.manage',
            },
            {
                title: t('Rating'),
                href: ratingsIndex(),
                icon: Star,
                permission: 'ratings.manage',
            },
            {
                title: t('Categorie'),
                href: categoriesIndex(),
                icon: FolderTree,
                permission: 'catalog.manage',
            },
            {
                title: t('Marche'),
                href: brandsIndex(),
                icon: Tag,
                permission: 'catalog.manage',
            },
            {
                title: t('Taglie'),
                href: sizeSystemsIndex(),
                icon: Ruler,
                permission: 'catalog.manage',
            },
            {
                title: t('Fornitori'),
                href: suppliersIndex(),
                icon: Truck,
                permission: 'costs.view',
            },
        ],
    },
    {
        title: t('Stampa [menu]'),
        icon: Printer,
        items: [
            {
                title: t('Etichette'),
                href: labelsCreate(),
                icon: Tags,
                permission: 'labels.print',
            },
            {
                title: t('Stampe'),
                href: printsIndex(),
                icon: FileCheck,
                permission: 'labels.print',
            },
        ],
    },
    {
        title: t('Gestione'),
        icon: Settings,
        items: [
            {
                title: t('Stampanti'),
                href: printersIndex(),
                icon: Printer,
                permission: 'settings.manage',
            },
            {
                title: t('Casse'),
                href: registersIndex(),
                icon: MonitorSmartphone,
                permission: 'settings.manage',
            },
            {
                title: t('Utenti'),
                href: usersIndex(),
                icon: Users,
                permission: 'settings.manage',
            },
            {
                title: t('Impostazioni'),
                href: shopSettingsEdit(),
                icon: Settings,
                permission: 'settings.manage',
            },
        ],
    },
];

export function AppSidebar() {
    const { auth } = usePage().props;
    const permissions = auth.user.permissions;
    const allowed = ({ permission }: AppNavItem) =>
        permissions.includes(permission);
    const entries = menu.flatMap((entry): AppNavEntry[] => {
        if (!('items' in entry)) {
            return allowed(entry) ? [entry] : [];
        }

        const items = entry.items.filter(allowed);

        return items.length > 0 ? [{ ...entry, items }] : [];
    });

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
                <NavMain entries={entries} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
