/** Gli importi sono in centesimi interi, l'aliquota è in percentuale: 22 per il 22%. */
export function addVat(cents: number, rate: number): number {
    return Math.round((cents * (100 + rate)) / 100);
}

export function removeVat(cents: number, rate: number): number {
    return Math.round((cents * 100) / (100 + rate));
}
