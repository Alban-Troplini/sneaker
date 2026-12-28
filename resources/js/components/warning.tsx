import { TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';

type Props = {
    title: string;
    children?: ReactNode;
};

/** Un problema da risolvere, in cima alla pagina. */
export function Warning({ title, children }: Props) {
    return (
        <Alert variant="destructive">
            <TriangleAlert aria-hidden="true" />
            <p className="font-medium wrap-anywhere">{title}</p>
            {children && (
                <AlertDescription className="wrap-anywhere">
                    {children}
                </AlertDescription>
            )}
        </Alert>
    );
}
