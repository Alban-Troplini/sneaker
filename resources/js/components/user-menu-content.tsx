import { language, t } from '@/lib/i18n';
import { Link, router, usePage } from '@inertiajs/react';
import { Languages, LogOut, Settings, Users } from 'lucide-react';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { logout } from '@/routes';
import { edit as editAppearance } from '@/routes/appearance';
import { update as updateLanguage } from '@/routes/language';
import { change as changePerson } from '@/routes/pin';
import { edit as editProfile } from '@/routes/profile';
import type { User } from '@/types';

type Props = {
    user: User;
};

export function UserMenuContent({ user }: Props) {
    const cleanup = useMobileNavigation();
    const { languages } = usePage().props;

    const handleLogout = () => {
        cleanup();
        router.flushAll();
    };

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                    <UserInfo user={user} showDetails />
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                <DropdownMenuItem asChild>
                    <Link
                        className="block w-full cursor-pointer"
                        href={
                            user.has_password ? editProfile() : editAppearance()
                        }
                        prefetch
                        onClick={cleanup}
                    >
                        <Settings className="mr-2" />
                        {t('Impostazioni')}
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuLabel className="flex items-center gap-2 text-xs font-normal text-muted-foreground">
                <Languages className="size-4" aria-hidden="true" />
                {t('Lingua')}
            </DropdownMenuLabel>
            <DropdownMenuRadioGroup
                value={language}
                onValueChange={(code) => {
                    cleanup();
                    router.put(updateLanguage.url(), { language: code });
                }}
            >
                {languages.map(({ code, name }) => (
                    <DropdownMenuRadioItem
                        key={code}
                        value={code}
                        lang={code}
                        className="cursor-pointer pointer-coarse:min-h-11"
                    >
                        {name}
                    </DropdownMenuRadioItem>
                ))}
            </DropdownMenuRadioGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link
                    className="block w-full cursor-pointer"
                    href={changePerson()}
                    as="button"
                    onClick={handleLogout}
                    data-test="change-person-button"
                >
                    <Users className="mr-2" />
                    {t('Cambia persona')}
                </Link>
            </DropdownMenuItem>
            <DropdownMenuItem asChild>
                <Link
                    className="block w-full cursor-pointer"
                    href={logout()}
                    as="button"
                    onClick={handleLogout}
                    data-test="logout-button"
                >
                    <LogOut className="mr-2" />
                    {t('Esci')}
                </Link>
            </DropdownMenuItem>
        </>
    );
}
