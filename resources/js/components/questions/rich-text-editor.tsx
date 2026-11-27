import { useHttp } from '@inertiajs/react';
import Image from '@tiptap/extension-image';
import { TableKit } from '@tiptap/extension-table';
import { EditorContent, useEditor } from '@tiptap/react';
import type { JSONContent } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import {
    Bold,
    Code,
    Heading2,
    ImagePlus,
    Italic,
    Link2,
    List,
    ListOrdered,
    Strikethrough,
    Table2,
    Underline,
} from 'lucide-react';
import { useId } from 'react';
import type { ChangeEvent } from 'react';
import InputError from '@/components/input-error';
import { useOrganization } from '@/components/organizations/organization-page';
import { Button } from '@/components/ui/button';
import { store } from '@/routes/organizations/question-media';

const UploadedImage = Image.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            mediaId: { default: null, rendered: false },
        };
    },
    parseHTML() {
        return [];
    },
    addInputRules() {
        return [];
    },
});

const extensions = [
    StarterKit.configure({
        link: { openOnClick: false, autolink: false, linkOnPaste: false },
        trailingNode: false,
    }),
    UploadedImage,
    TableKit,
];

export const emptyDocument: JSONContent = {
    type: 'doc',
    content: [{ type: 'paragraph' }],
};

export function RichTextEditor({
    label,
    value,
    onChange,
    onUpload,
    error,
    compact,
}: {
    label: string;
    value: JSONContent | null;
    onChange: (document: JSONContent) => void;
    onUpload: (active: boolean) => void;
    error?: string;
    compact?: boolean;
}) {
    const id = useId();
    const { id: organizationId } = useOrganization();
    const upload = useHttp<
        { image: File | null },
        { id: string; url: string; alt: string }
    >(null, { image: null });
    const editor = useEditor({
        extensions,
        content: value ?? emptyDocument,
        immediatelyRender: false,
        shouldRerenderOnTransaction: true,
        editorProps: {
            attributes: {
                role: 'textbox',
                'aria-multiline': 'true',
                'aria-labelledby': id,
                class:
                    'question-rich-text px-3 py-3 focus:outline-none ' +
                    (compact ? 'min-h-16' : 'min-h-44'),
            },
        },
        onUpdate: ({ editor }) => onChange(editor.getJSON()),
    });

    if (!editor) {
        return (
            <div
                className="h-24 animate-pulse rounded-md bg-muted"
                aria-label={label}
            />
        );
    }

    const tools = [
        {
            name: 'Tebal',
            icon: Bold,
            active: editor.isActive('bold'),
            run: () => editor.chain().focus().toggleBold().run(),
        },
        {
            name: 'Miring',
            icon: Italic,
            active: editor.isActive('italic'),
            run: () => editor.chain().focus().toggleItalic().run(),
        },
        {
            name: 'Garis bawah',
            icon: Underline,
            active: editor.isActive('underline'),
            run: () => editor.chain().focus().toggleUnderline().run(),
        },
        {
            name: 'Coret',
            icon: Strikethrough,
            active: editor.isActive('strike'),
            run: () => editor.chain().focus().toggleStrike().run(),
        },
        {
            name: 'Judul',
            icon: Heading2,
            active: editor.isActive('heading', { level: 2 }),
            run: () => editor.chain().focus().toggleHeading({ level: 2 }).run(),
        },
        {
            name: 'Daftar berpoin',
            icon: List,
            active: editor.isActive('bulletList'),
            run: () => editor.chain().focus().toggleBulletList().run(),
        },
        {
            name: 'Daftar bernomor',
            icon: ListOrdered,
            active: editor.isActive('orderedList'),
            run: () => editor.chain().focus().toggleOrderedList().run(),
        },
        {
            name: 'Kode sebaris',
            icon: Code,
            active: editor.isActive('code'),
            run: () => editor.chain().focus().toggleCode().run(),
        },
        {
            name: 'Blok kode',
            icon: Code,
            active: editor.isActive('codeBlock'),
            run: () => editor.chain().focus().toggleCodeBlock().run(),
        },
        {
            name: 'Tautan',
            icon: Link2,
            active: editor.isActive('link'),
            run: () => {
                const value = window.prompt(
                    'URL tautan (HTTP atau HTTPS)',
                    editor.getAttributes('link').href ?? '',
                );
                if (value === '') {
                    return editor
                        .chain()
                        .focus()
                        .extendMarkRange('link')
                        .unsetLink()
                        .run();
                }
                return (
                    value !== null &&
                    /^https?:\/\//i.test(value) &&
                    editor
                        .chain()
                        .focus()
                        .extendMarkRange('link')
                        .setLink({ href: value })
                        .run()
                );
            },
        },
        {
            name: 'Sisipkan tabel',
            icon: Table2,
            active: editor.isActive('table'),
            run: () =>
                editor
                    .chain()
                    .focus()
                    .insertTable({ rows: 3, cols: 3, withHeaderRow: true })
                    .run(),
        },
    ];

    async function selectImage(event: ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0];
        event.target.value = '';

        if (!file || !editor) {
            return;
        }

        onUpload(true);
        upload.clearErrors();
        upload.setData('image', file);
        let validationFailed = false;

        try {
            const media = await upload.submit(store(organizationId), {
                onError: () => {
                    validationFailed = true;
                },
            });
            if (editor.isDestroyed) {
                return;
            }
            editor
                .chain()
                .focus()
                .insertContent({
                    type: 'image',
                    attrs: {
                        mediaId: media.id,
                        src: media.url,
                        alt: media.alt,
                    },
                })
                .run();
        } catch {
            if (!validationFailed) {
                upload.setError('image', 'Gambar gagal diunggah. Coba lagi.');
            }
        } finally {
            onUpload(false);
        }
    }

    return (
        <div className="space-y-2">
            <p id={id} className="text-sm font-medium">
                {label}
            </p>
            <div className="overflow-hidden rounded-md border border-input focus-within:ring-1 focus-within:ring-ring">
                <div
                    role="toolbar"
                    aria-label={'Pemformatan ' + label}
                    className="flex flex-wrap items-center gap-1 border-b bg-muted/40 p-1"
                >
                    {tools.map(({ name, icon: Icon, active, run }) => (
                        <Button
                            key={name}
                            type="button"
                            variant={active ? 'secondary' : 'ghost'}
                            size="icon"
                            className="size-8"
                            title={name}
                            aria-label={name}
                            aria-pressed={active}
                            onClick={run}
                        >
                            <Icon />
                        </Button>
                    ))}
                    <label className="inline-flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-xs focus-within:ring-2 focus-within:ring-ring hover:bg-accent">
                        <ImagePlus className="size-4" aria-hidden />
                        {upload.processing ? 'Mengunggah…' : 'Gambar'}
                        <input
                            aria-label={'Unggah gambar untuk ' + label}
                            type="file"
                            accept="image/png,image/jpeg,image/gif,image/webp"
                            className="sr-only"
                            onChange={(event) => {
                                void selectImage(event);
                            }}
                            disabled={upload.processing}
                        />
                    </label>
                </div>
                {editor.isActive('table') && (
                    <div className="flex flex-wrap gap-1 border-b p-1">
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() =>
                                editor.chain().focus().addRowAfter().run()
                            }
                        >
                            Tambah baris
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() =>
                                editor.chain().focus().addColumnAfter().run()
                            }
                        >
                            Tambah kolom
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() =>
                                editor.chain().focus().deleteTable().run()
                            }
                        >
                            Hapus tabel
                        </Button>
                    </div>
                )}
                <div className="overflow-x-auto">
                    <EditorContent editor={editor} />
                </div>
            </div>
            <InputError message={error ?? upload.errors.image} />
        </div>
    );
}
