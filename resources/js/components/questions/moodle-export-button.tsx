import { Form } from '@inertiajs/react';
import { Download } from 'lucide-react';
import InputError from '@/components/input-error';
import { useOrganization } from '@/components/organizations/organization-page';
import { Button } from '@/components/ui/button';
import { store } from '@/routes/organizations/exports';

type Selection =
    | { mode: 'selection'; question_ids: string[] }
    | { mode: 'filter'; filters: Record<string, string | number> };

export function MoodleExportButton({
    selection,
    label,
}: {
    selection: Selection;
    label: string;
}) {
    const organization = useOrganization();

    return (
        <Form action={store(organization.id)} transform={() => selection}>
            {({ errors, processing }) => (
                <>
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={processing}
                    >
                        <Download aria-hidden />{' '}
                        {processing ? 'Menyiapkan…' : label}
                    </Button>
                    <InputError
                        role="alert"
                        message={errors.export ?? errors.question_ids}
                    />
                </>
            )}
        </Form>
    );
}
