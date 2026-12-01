import type { ReactNode } from 'react';

/**
 * A deliberately small Markdown renderer for answers: paragraphs, `-`/`*` and numbered lists,
 * `**bold**`, and `[R12]` citations as buttons. It builds React elements only, never HTML, so
 * model output can't inject markup. Anything else shows as plain text.
 */

const INLINE = /(\*\*[^*\n]+\*\*|\[R\d+\])/g;
const BULLET = /^\s*[-*•]\s+(.*)$/;
const NUMBERED = /^\s*\d+[.)]\s+(.*)$/;
const HEADING = /^\s*#{1,6}\s+(.*)$/;

type Block =
    | { kind: 'p'; lines: string[] }
    | { kind: 'ul' | 'ol'; items: string[] };

function blocks(text: string): Block[] {
    const result: Block[] = [];
    let current: Block | null = null;

    const flush = () => {
        if (current !== null) {
            result.push(current);
            current = null;
        }
    };

    for (const raw of text.replace(/\r\n?/g, '\n').split('\n')) {
        const line = raw.replace(HEADING, '$1');

        if (line.trim() === '') {
            flush();
            continue;
        }

        const bullet = BULLET.exec(line);
        const numbered = bullet === null ? NUMBERED.exec(line) : null;
        const kind = bullet !== null ? 'ul' : numbered !== null ? 'ol' : 'p';
        const content = (bullet ?? numbered)?.[1] ?? line;
        const open = current as Block | null;

        if (kind === 'p') {
            if (open?.kind === 'p') {
                open.lines.push(content);
            } else {
                flush();
                current = { kind: 'p', lines: [content] };
            }
        } else if (open !== null && open.kind === kind) {
            open.items.push(content);
        } else {
            flush();
            current = { kind, items: [content] };
        }
    }

    flush();

    return result;
}

function inline(
    text: string,
    key: string,
    onCite: (id: number) => void,
    citable: (id: number) => boolean,
): ReactNode[] {
    return text
        .split(INLINE)
        .filter((part) => part !== '')
        .map((part, index) => {
            const k = `${key}-${index}`;
            const citation = /^\[R(\d+)\]$/.exec(part);

            if (citation !== null) {
                const id = Number(citation[1]);

                if (!citable(id)) {
                    return <span key={k}>{part}</span>;
                }

                return (
                    <button
                        key={k}
                        type="button"
                        data-testid="citation"
                        onClick={() => onCite(id)}
                        aria-label={`Open review R${id}`}
                        className="mx-0.5 inline-flex min-h-7 min-w-11 items-center justify-center rounded-md bg-blue-50 px-1.5 align-baseline text-xs font-medium text-blue-700 tabular-nums hover:bg-blue-100 focus-visible:ring-2 focus-visible:ring-blue-600/40 focus-visible:outline-none dark:bg-blue-950 dark:text-blue-300 dark:hover:bg-blue-900"
                    >
                        R{id}
                    </button>
                );
            }

            if (part.startsWith('**') && part.endsWith('**')) {
                return (
                    <strong key={k} className="font-semibold">
                        {part.slice(2, -2)}
                    </strong>
                );
            }

            return <span key={k}>{part}</span>;
        });
}

export default function AnswerMarkdown({
    text,
    onCite,
    citable,
}: {
    text: string;
    onCite: (id: number) => void;
    citable: (id: number) => boolean;
}) {
    return (
        <div className="flex flex-col gap-2 break-words">
            {blocks(text).map((block, index) => {
                const key = `b${index}`;

                if (block.kind === 'p') {
                    return (
                        <p key={key}>
                            {block.lines.map((line, i) => (
                                <span key={`${key}-${i}`}>
                                    {i > 0 && <br />}
                                    {inline(
                                        line,
                                        `${key}-${i}`,
                                        onCite,
                                        citable,
                                    )}
                                </span>
                            ))}
                        </p>
                    );
                }

                const items = block.items.map((item, i) => (
                    <li key={`${key}-${i}`}>
                        {inline(item, `${key}-${i}`, onCite, citable)}
                    </li>
                ));

                return block.kind === 'ul' ? (
                    <ul key={key} className="list-disc space-y-1 pl-5">
                        {items}
                    </ul>
                ) : (
                    <ol key={key} className="list-decimal space-y-1 pl-5">
                        {items}
                    </ol>
                );
            })}
        </div>
    );
}
