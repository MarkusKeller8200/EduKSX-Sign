import type { FolderNode } from '@eduksx/ui';
import type { Folder } from '@/types/shared';

export const ROOT = 'root';

/** Baum für `FolderTree` mit der obersten Ebene als erstem Eintrag. */
export function folderTree(folders: Folder[]): FolderNode[] {
    const children = (parent: string | null): FolderNode[] =>
        folders
            .filter((f) => f.parent_id === parent)
            .sort((a, b) => a.name.localeCompare(b.name, 'de-CH'))
            .map((f) => ({
                id: f.id,
                name: f.name,
                children: children(f.id),
            }));

    return [{ id: ROOT, name: 'Meine Ablage', children: children(null) }];
}

/** Alle Ordner mit Pfad, alphabetisch: «Verträge › 2026». */
export function folderPaths(
    folders: Folder[],
): { id: string; label: string; ids: string[] }[] {
    const byId = new Map(folders.map((f) => [f.id, f]));

    return folders
        .map((folder) => {
            const names: string[] = [];
            const ids: string[] = [];
            let at: Folder | undefined = folder;
            while (at && ids.length < 50) {
                names.unshift(at.name);
                ids.unshift(at.id);
                at = at.parent_id ? byId.get(at.parent_id) : undefined;
            }

            return { id: folder.id, label: names.join(' › '), ids };
        })
        .sort((a, b) => a.label.localeCompare(b.label, 'de-CH'));
}
