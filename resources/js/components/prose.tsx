import type { ReactNode } from 'react';

/** Fliesstext der öffentlichen Seiten. */
export default function Prose({ children }: { children: ReactNode }) {
    return (
        <div className="flex max-w-3xl flex-col gap-4 leading-relaxed [&_a]:underline [&_a]:underline-offset-4 [&_h2]:mt-4 [&_h2]:text-lg [&_h2]:font-semibold [&_li]:mt-1 [&_ol]:list-decimal [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:pl-6">
            {children}
        </div>
    );
}
