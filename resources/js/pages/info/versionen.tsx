import { Markdown } from '@eduksx/ui';
import PlainLayout from '@/layouts/plain-layout';

export default function Versions({
    title,
    changelog,
    version,
}: {
    title: string;
    changelog: string;
    version: string;
}) {
    return (
        <PlainLayout title={title}>
            <p className="text-sm text-muted-foreground">
                Installiert ist Version {version}.
            </p>
            <Markdown
                source={changelog.slice(
                    Math.max(0, changelog.indexOf('\n## ')),
                )}
            />
        </PlainLayout>
    );
}
