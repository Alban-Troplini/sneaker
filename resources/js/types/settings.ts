/** I dati dell'azienda: vuoto vuol dire non ancora scritto. */
export type CompanySettings = Record<
    | 'name'
    | 'address'
    | 'zip'
    | 'city'
    | 'province'
    | 'vat_number'
    | 'tax_code'
    | 'phone'
    | 'email'
    | 'tax_regime'
    | 'rea'
    | 'notice',
    string | null
>;

export type MailboxSettings = {
    host: string | null;
    port: number;
    encryption: 'starttls' | 'tls' | 'nessuna';
    username: string | null;
    from: string | null;
    /** La password non arriva mai alla pagina. */
    has_password: boolean;
};
