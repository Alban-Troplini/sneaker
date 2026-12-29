import { http } from '@inertiajs/react';

/** La risposta a una richiesta in JSON, con il motivo se non è riuscita. */
export type JsonAnswer<Data> =
    | { ok: true; data: Data }
    | {
          ok: false;
          /** Zero se la risposta non è arrivata. */
          status: number;
          message: string;
          /** Gli importi mostrati non valgono più: vanno riletti e confermati. */
          changed: boolean;
          /** Cosa correggere, campo per campo. */
          errors: Record<string, string>;
      };

/**
 * Una richiesta in JSON senza cambiare pagina.
 *
 * @param lost cosa dire se non si sa com'è andata, per esempio senza rete
 */
export async function requestJson<Data>(
    { url, method }: { url: string; method: string },
    data: Record<string, unknown> | undefined,
    lost: string,
): Promise<JsonAnswer<Data>> {
    try {
        const response = await http.getClient().request({
            url,
            method: method as 'get',
            data,
            headers: { Accept: 'application/json' },
        });

        return { ok: true, data: JSON.parse(response.data) as Data };
    } catch (error) {
        const response =
            error instanceof Error && 'response' in error
                ? (error.response as { status: number; data: string })
                : null;
        const status = response?.status ?? 0;
        const refused =
            response && status === 422
                ? (JSON.parse(response.data) as {
                      message: string;
                      changed?: boolean;
                      errors?: Record<string, string[]>;
                  })
                : null;

        return {
            ok: false,
            status,
            message: refused?.message ?? lost,
            changed: refused?.changed ?? false,
            errors: Object.fromEntries(
                Object.entries(refused?.errors ?? {}).map(
                    ([field, messages]) => [field, messages[0] ?? ''],
                ),
            ),
        };
    }
}
