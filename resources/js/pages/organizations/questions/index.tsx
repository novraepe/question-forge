import { Link } from '@inertiajs/react';
import { ArrowRight, Plus } from 'lucide-react';
import {
    OrganizationPage,
    useOrganization,
} from '@/components/organizations/organization-page';
import { Pagination } from '@/components/organizations/pagination';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/organizations/questions';
import type { Paginated } from '@/types/organization';
import { questionTypes } from '@/types/question';
import type { QuestionType } from '@/types/question';

export default function QuestionDrafts({
    questions,
}: {
    questions: Paginated<{
        id: string;
        name: string;
        question_type: QuestionType;
    }>;
}) {
    const organization = useOrganization();

    return (
        <OrganizationPage
            title="Draf soal"
            action={
                <Button asChild>
                    <Link href={create(organization.id)}>
                        <Plus aria-hidden /> Buat soal
                    </Link>
                </Button>
            }
        >
            {questions.data.length ? (
                <ul className="divide-y overflow-hidden rounded-xl border">
                    {questions.data.map((question) => (
                        <li key={question.id}>
                            <Link
                                href={edit([organization.id, question.id])}
                                className="flex items-center justify-between gap-3 p-4 transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset"
                            >
                                <span className="min-w-0">
                                    <span className="block font-medium break-words">
                                        {question.name}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {questionTypes[question.question_type]}
                                    </span>
                                </span>
                                <ArrowRight
                                    className="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                    Belum ada draf soal.
                </p>
            )}
            <Pagination
                records={questions}
                pageHref={(page) => index(organization.id, { query: { page } })}
            />
        </OrganizationPage>
    );
}
