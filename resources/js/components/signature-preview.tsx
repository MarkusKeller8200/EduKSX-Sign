import { SignatureMark } from '@/components/annotation-marks';

/** Gespeicherte Unterschrift auf weissem Grund, wie sie im Dokument erscheint. */
export default function SignaturePreview({ content }: { content: string }) {
    return (
        <div
            role="img"
            aria-label="Ihre gespeicherte Unterschrift"
            className="flex h-40 w-full items-center justify-center rounded-md border border-border bg-white p-4 text-black"
        >
            <SignatureMark content={content} fontSize="1.5rem" />
        </div>
    );
}
