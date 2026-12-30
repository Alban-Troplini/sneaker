import { t } from '@/lib/i18n';
import { FormField } from '@/components/form-field';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type Props = {
    id: string;
    label: string;
    value: string;
    locations: { id: number; name: string }[];
    error?: string;
    onChange: (value: string) => void;
};

export function LocationSelect({
    id,
    label,
    value,
    locations,
    error,
    onChange,
}: Props) {
    return (
        <FormField id={id} label={label} error={error}>
            <Select value={value} onValueChange={onChange}>
                <SelectTrigger id={id} className="w-full">
                    <SelectValue placeholder={t('Scegli la sede')} />
                </SelectTrigger>
                <SelectContent>
                    {locations.map((location) => (
                        <SelectItem
                            key={location.id}
                            value={String(location.id)}
                        >
                            {location.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </FormField>
    );
}
