import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { toUrl } from '@/lib/utils';
import type { NavGroup, NavItem } from '@/types';

/** Con poche voci, come per il venditore, le categorie non servono. */
const MAX_FLAT_ITEMS = 7;

type Entry = NavItem | NavGroup;

function isGroup(entry: Entry): entry is NavGroup {
    return 'items' in entry;
}

/**
 * Il menu laterale. Si vede aperta una categoria sola: all'inizio, e a ogni
 * cambio di pagina, quella della pagina in cui si è.
 */
export function NavMain({ entries }: { entries: Entry[] }) {
    const { currentUrl } = useCurrentUrl();
    const { state, isMobile } = useSidebar();

    /** Vale anche per le pagine interne: `/carichi/5` sta in Carichi. */
    const isActive = ({ href }: NavItem) =>
        currentUrl === toUrl(href) || currentUrl.startsWith(`${toUrl(href)}/`);

    const flat = entries.flatMap((entry) =>
        isGroup(entry) ? entry.items : [entry],
    );
    const visible: Entry[] = flat.length <= MAX_FLAT_ITEMS ? flat : entries;
    const active =
        visible.filter(isGroup).find(({ items }) => items.some(isActive))
            ?.title ?? null;

    const [open, setOpen] = useState(active);
    const [previous, setPrevious] = useState(active);

    if (active !== previous) {
        setPrevious(active);
        setOpen(active);
    }

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>{t('Menu')}</SidebarGroupLabel>
            <SidebarMenu>
                {visible.map((entry) => {
                    if (!isGroup(entry)) {
                        return (
                            <NavLink
                                key={entry.title}
                                item={entry}
                                active={isActive(entry)}
                            />
                        );
                    }

                    // Ridotto alle icone non c'è posto per le voci: si aprono di lato.
                    return state === 'collapsed' && !isMobile ? (
                        <SideGroup
                            key={entry.title}
                            group={entry}
                            active={entry.title === active}
                            isActive={isActive}
                        />
                    ) : (
                        <FoldingGroup
                            key={entry.title}
                            group={entry}
                            active={entry.title === active}
                            isActive={isActive}
                            open={entry.title === open}
                            onOpenChange={(next) =>
                                setOpen(next ? entry.title : null)
                            }
                        />
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}

/** Su telefono il menu copre la pagina: scelta la voce, si toglie. */
function useCloseOnPhone() {
    const { setOpenMobile } = useSidebar();

    return () => setOpenMobile(false);
}

function NavLink({ item, active }: { item: NavItem; active: boolean }) {
    const close = useCloseOnPhone();

    return (
        <SidebarMenuItem>
            <SidebarMenuButton
                asChild
                isActive={active}
                tooltip={{ children: item.title }}
                className="pointer-coarse:h-11"
            >
                <Link href={item.href} prefetch onClick={close}>
                    {item.icon && <item.icon />}
                    <span>{item.title}</span>
                </Link>
            </SidebarMenuButton>
        </SidebarMenuItem>
    );
}

type GroupProps = {
    group: NavGroup;
    /** Contiene la pagina in cui si è. */
    active: boolean;
    isActive: (item: NavItem) => boolean;
};

function FoldingGroup({
    group,
    active,
    isActive,
    open,
    onOpenChange,
}: GroupProps & { open: boolean; onOpenChange: (open: boolean) => void }) {
    const close = useCloseOnPhone();

    return (
        <Collapsible asChild open={open} onOpenChange={onOpenChange}>
            <SidebarMenuItem>
                <CollapsibleTrigger asChild>
                    <SidebarMenuButton
                        // Da chiusa, la categoria dice comunque dove si è.
                        isActive={active && !open}
                        className="group/category pointer-coarse:h-11"
                    >
                        <group.icon />
                        <span>{group.title}</span>
                        <ChevronRight
                            aria-hidden="true"
                            className="ml-auto transition-transform group-data-[state=open]/category:rotate-90"
                        />
                    </SidebarMenuButton>
                </CollapsibleTrigger>
                <CollapsibleContent>
                    <SidebarMenuSub className="mr-0 pr-0">
                        {group.items.map((item) => (
                            <SidebarMenuSubItem key={item.title}>
                                <SidebarMenuSubButton
                                    asChild
                                    isActive={isActive(item)}
                                    className="h-8 pointer-coarse:h-11"
                                >
                                    <Link
                                        href={item.href}
                                        prefetch
                                        onClick={close}
                                    >
                                        <span>{item.title}</span>
                                    </Link>
                                </SidebarMenuSubButton>
                            </SidebarMenuSubItem>
                        ))}
                    </SidebarMenuSub>
                </CollapsibleContent>
            </SidebarMenuItem>
        </Collapsible>
    );
}

function SideGroup({ group, active, isActive }: GroupProps) {
    return (
        <SidebarMenuItem>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <SidebarMenuButton
                        isActive={active}
                        aria-label={group.title}
                    >
                        <group.icon />
                    </SidebarMenuButton>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    side="right"
                    align="start"
                    className="min-w-44"
                >
                    <DropdownMenuLabel>{group.title}</DropdownMenuLabel>
                    {group.items.map((item) => (
                        <DropdownMenuItem
                            key={item.title}
                            asChild
                            className={
                                isActive(item)
                                    ? 'min-h-11 bg-accent font-medium'
                                    : 'min-h-11'
                            }
                        >
                            <Link href={item.href}>{item.title}</Link>
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>
        </SidebarMenuItem>
    );
}
