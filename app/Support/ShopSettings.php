<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Le impostazioni del negozio, con il valore da usare finché nessuno le cambia.
 */
class ShopSettings
{
    /** Il termine di reso si può allungare fino a qui. */
    public const MAX_RETURN_DAYS = 30;

    private const PRINT_FOLDER = 'print_folder';

    private const RETURN_DAYS = 'return_days';

    private const COMPANY = 'company_';

    private const MAIL = 'mail_';

    private const MAIL_FIELDS = ['host', 'port', 'encryption', 'username', 'password', 'from'];

    private const DEFAULTS = [
        self::PRINT_FOLDER => 'C:\scontrini',
        self::RETURN_DAYS => '15',
        self::COMPANY.'notice' => 'Copia di cortesia: documento non valido ai fini fiscali.',
        self::MAIL.'port' => '587',
        self::MAIL.'encryption' => MailboxSettings::STARTTLS,
    ];

    public function printFolder(): string
    {
        return $this->read([self::PRINT_FOLDER])[self::PRINT_FOLDER] ?? self::DEFAULTS[self::PRINT_FOLDER];
    }

    public function setPrintFolder(string $folder): void
    {
        $this->write([self::PRINT_FOLDER => $folder]);
    }

    /** Entro quanti giorni si rende un pezzo per taglia o ripensamento. */
    public function returnDays(): int
    {
        return (int) ($this->read([self::RETURN_DAYS])[self::RETURN_DAYS] ?? self::DEFAULTS[self::RETURN_DAYS]);
    }

    public function setReturnDays(int $days): void
    {
        $this->write([self::RETURN_DAYS => (string) $days]);
    }

    public function company(): InvoiceCompany
    {
        return InvoiceCompany::from($this->group(self::COMPANY, InvoiceCompany::FIELDS));
    }

    /**
     * @param  array<string, string|null>  $data
     */
    public function setCompany(array $data): void
    {
        $this->write($this->prefixed(self::COMPANY, array_intersect_key($data, array_flip(InvoiceCompany::FIELDS))));
    }

    public function mailbox(): MailboxSettings
    {
        $data = $this->group(self::MAIL, self::MAIL_FIELDS);

        return new MailboxSettings(
            $data['host'],
            (int) $data['port'],
            (string) $data['encryption'],
            $data['username'],
            $this->decrypt($data['password']),
            $data['from'],
        );
    }

    /**
     * Senza una password nuova resta quella di prima; senza nome utente non serve.
     *
     * @param  array{host: string, port: int|string, encryption: string, username: string|null, from: string}  $data
     */
    public function setMailbox(array $data, #[\SensitiveParameter] ?string $password): void
    {
        $values = $this->prefixed(self::MAIL, [
            'host' => $data['host'],
            'port' => (string) $data['port'],
            'encryption' => $data['encryption'],
            'username' => $data['username'],
            'from' => $data['from'],
        ]);

        if ($data['username'] === null) {
            $values[self::MAIL.'password'] = null;
        } elseif ($password !== null) {
            $values[self::MAIL.'password'] = Crypt::encryptString($password);
        }

        $this->write($values);
    }

    /** Con una chiave dell'app cambiata la password non si legge più: va riscritta. */
    private function decrypt(?string $value): ?string
    {
        try {
            return $value === null ? null : Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, string|null>
     */
    private function group(string $prefix, array $fields): array
    {
        $values = $this->read(array_map(fn (string $field) => $prefix.$field, $fields));

        return array_combine($fields, array_map(
            fn (string $field) => $values[$prefix.$field] ?? self::DEFAULTS[$prefix.$field] ?? null,
            $fields,
        ));
    }

    /**
     * @param  array<string, string|null>  $data
     * @return array<string, string|null>
     */
    private function prefixed(string $prefix, array $data): array
    {
        return array_combine(array_map(fn (string $field) => $prefix.$field, array_keys($data)), $data);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, string|null>
     */
    private function read(array $keys): array
    {
        return Setting::query()->whereIn('key', $keys)->pluck('value', 'key')->all();
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private function write(array $values): void
    {
        DB::transaction(function () use ($values): void {
            foreach ($values as $key => $value) {
                Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
            }
        });
    }
}
