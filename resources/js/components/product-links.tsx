import { Link, usePage } from '@inertiajs/react';
import { Calculator, Euro, Palette, Shirt, Star, Truck } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { edit } from '@/routes/products';
import { show as showCosts } from '@/routes/products/costs';
import { edit as editPrices } from '@/routes/products/prices';
import { edit as editRatings } from '@/routes/products/ratings';
import { edit as editSuppliers } from '@/routes/products/suppliers';
import { edit as editVariants } from '@/routes/products/variants';
import type { Permission } from '@/types';

const pages = [
    {
        key: 'form',
        label: 'Scheda prodotto',
        icon: Shirt,
        href: edit,
        permission: 'catalog.manage',
    },
    {
        key: 'variants',
        label: 'Colori e taglie',
        icon: Palette,
        href: editVariants,
        permission: 'catalog.manage',
    },
    {
        key: 'prices',
        label: 'Prezzi e storico',
        icon: Euro,
        href: editPrices,
        permission: 'catalog.manage',
    },
    {
        key: 'suppliers',
        label: 'Fornitori e costi',
        icon: Truck,
        href: editSuppliers,
        permission: 'costs.view',
    },
    {
        key: 'costs',
        label: 'Costo medio',
        icon: Calculator,
        href: showCosts,
        permission: 'costs.view',
    },
    {
        key: 'ratings',
        label: 'Rating',
        icon: Star,
        href: editRatings,
        permission: 'ratings.manage',
    },
] as const satisfies readonly {
    permission: Permission;
    [key: string]: unknown;
}[];

type Props = {
    productId: number;
    current: (typeof pages)[number]['key'];
};

/** I pulsanti per passare alle altre pagine dello stesso prodotto. */
export function ProductLinks({ productId, current }: Props) {
    const { permissions } = usePage().props.auth.user;

    return (
        <div className="grid gap-2 sm:grid-cols-2 md:grid-cols-1 lg:grid-cols-2">
            {pages
                .filter(
                    (page) =>
                        page.key !== current &&
                        permissions.includes(page.permission),
                )
                .map(({ key, label, icon: Icon, href }) => (
                    <Button key={key} variant="outline" asChild>
                        <Link href={href(productId)}>
                            <Icon />
                            {label}
                        </Link>
                    </Button>
                ))}
        </div>
    );
}
