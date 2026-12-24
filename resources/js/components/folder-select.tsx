import { NativeSelect } from '@eduksx/ui';
import { folderPaths } from '@/lib/folders';
import type { Folder } from '@/types/shared';

/** Auswahl eines Ordners mit vollem Pfad; leer = oberste Ebene. */
export default function FolderSelect({
    folders,
    exclude,
    value,
    onChange,
    ...props
}: {
    folders: Folder[];
    /** Ordner, der samt Unterordnern nicht wählbar ist */
    exclude?: string;
    value: string;
    onChange: (id: string) => void;
    id?: string;
}) {
    const paths = folderPaths(folders);

    return (
        <NativeSelect
            {...props}
            value={value}
            onChange={(e) => onChange(e.target.value)}
        >
            <option value="">Oberste Ebene</option>
            {paths
                .filter((p) => !exclude || !p.ids.includes(exclude))
                .map((p) => (
                    <option key={p.id} value={p.id}>
                        {p.label}
                    </option>
                ))}
        </NativeSelect>
    );
}
