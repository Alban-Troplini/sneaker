/** Gli stessi valori di App\Enums\Permission. */
export type Permission =
    | 'sales.create'
    | 'documents.issue'
    | 'stock.view'
    | 'stock.transfer'
    | 'returns.create'
    | 'goods.receive'
    | 'labels.print'
    | 'stock.adjust'
    | 'catalog.manage'
    | 'costs.view'
    | 'ratings.manage'
    | 'reports.all'
    | 'settings.manage';

export type User = {
    id: number;
    name: string;
    /** I venditori possono non averla. */
    email: string | null;
    role: string;
    has_password: boolean;
    permissions: Permission[];
};

export type Auth = {
    user: User;
};
