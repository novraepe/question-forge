export type OrganizationSummary = {
    id: string;
    name: string;
};

export type OrganizationContext = OrganizationSummary & {
    canManage: boolean;
    canAuthor: boolean;
    canReview: boolean;
};

export type OrganizationRole = 'administrator' | 'teacher' | 'reviewer';

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
};

export type AcademicKind = 'academicYears' | 'subjects' | 'categories';
