import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    Building2,
    CalendarDays,
    ClipboardCheck,
    Tags,
    FileQuestion,
    FileDown,
    FileUp,
    FolderTree,
    LayoutGrid,
    Sparkles,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { show } from '@/routes/organizations';
import { index as academicYears } from '@/routes/organizations/academic-years';
import { index as aiAssistant } from '@/routes/organizations/ai';
import { index as categories } from '@/routes/organizations/categories';
import { index as memberships } from '@/routes/organizations/memberships';
import { index as exports } from '@/routes/organizations/exports';
import { index as imports } from '@/routes/organizations/imports';
import { index as bank } from '@/routes/organizations/questions';
import { index as reviews } from '@/routes/organizations/reviews';
import { index as tags } from '@/routes/organizations/tags';
import { index as subjects } from '@/routes/organizations/subjects';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { organizationContext } = usePage().props;
    const workspaceItems: NavItem[] = [
        { title: 'Organisasi', href: dashboard(), icon: Building2 },
    ];
    const groups = [{ label: 'Ruang kerja', items: workspaceItems }];

    if (organizationContext) {
        const { id, canManage, canReview, canAuthor } = organizationContext;

        workspaceItems.push({
            title: 'Ringkasan',
            href: show(id),
            icon: LayoutGrid,
        });

        const academicItems: NavItem[] = [
            {
                title: 'Tahun akademik',
                href: academicYears(id),
                icon: CalendarDays,
            },
            { title: 'Mata pelajaran', href: subjects(id), icon: BookOpen },
        ];
        const questionItems: NavItem[] = [
            { title: 'Bank soal', href: bank(id), icon: FileQuestion },
            { title: 'Kategori soal', href: categories(id), icon: FolderTree },
        ];
        const reviewAndExportItems: NavItem[] = [];
        const administrationItems: NavItem[] = [];

        if (canManage) {
            questionItems.push({
                title: 'Tag soal',
                href: tags(id),
                icon: Tags,
            });
            administrationItems.push({
                title: 'Anggota',
                href: memberships(id),
                icon: Users,
            });
        }

        if (canReview) {
            reviewAndExportItems.push({
                title: 'Antrean review',
                href: reviews(id),
                icon: ClipboardCheck,
            });
        }

        if (canAuthor) {
            questionItems.push(
                { title: 'Asisten AI', href: aiAssistant(id), icon: Sparkles },
                { title: 'Impor dokumen', href: imports(id), icon: FileUp },
            );
            reviewAndExportItems.push({
                title: 'Ekspor Moodle',
                href: exports(id),
                icon: FileDown,
            });
        }

        groups.push(
            { label: 'Akademik', items: academicItems },
            { label: 'Penyusunan soal', items: questionItems },
            { label: 'Review dan ekspor', items: reviewAndExportItems },
            { label: 'Administrasi', items: administrationItems },
        );
    }

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent role="navigation" aria-label="Navigasi utama">
                {groups
                    .filter(({ items }) => items.length > 0)
                    .map(({ label, items }) => (
                        <NavMain key={label} label={label} items={items} />
                    ))}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
