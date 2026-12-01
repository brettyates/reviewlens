import { Form, Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import ConversationController from '@/actions/App/Http/Controllers/ConversationController';
import MessageController from '@/actions/App/Http/Controllers/MessageController';
import SubjectController from '@/actions/App/Http/Controllers/SubjectController';
import AnswerMarkdown from '@/components/answer-markdown';
import ReviewSheet from '@/components/review-sheet';
import { formatDateTime, formatNumber } from '@/lib/format';
import {
    rememberConversation,
    savedConversations,
    type SavedConversation,
} from '@/lib/conversations';
import { cn } from '@/lib/utils';
import type { ChatMessage, Conversation, Subject } from '@/types';

function Pending({ reviewCount }: { reviewCount: number }) {
    const [seconds, setSeconds] = useState(0);

    useEffect(() => {
        const timer = window.setInterval(() => setSeconds((s) => s + 1), 1000);

        return () => window.clearInterval(timer);
    }, []);

    return (
        <div
            data-testid="answer-pending"
            role="status"
            className="flex items-center gap-3 rounded-xl border border-border bg-card p-3 text-sm text-muted-foreground"
        >
            <span
                aria-hidden
                className="size-4 shrink-0 animate-spin rounded-full border-2 border-border border-t-primary"
            />
            <span>
                Reading {formatNumber(reviewCount)} reviews… usually 10–30
                seconds ({seconds}s)
            </span>
        </div>
    );
}

function Message({
    message,
    reviewCount,
    onCite,
    citable,
}: {
    message: ChatMessage;
    reviewCount: number;
    onCite: (id: number) => void;
    citable: (id: number) => boolean;
}) {
    if (message.role === 'user') {
        return (
            <li className="flex justify-end">
                <p
                    data-testid="question"
                    className="max-w-[85%] rounded-2xl rounded-br-sm bg-primary px-3 py-2 text-sm break-words whitespace-pre-line text-primary-foreground"
                >
                    {message.content}
                </p>
            </li>
        );
    }

    if (message.status === 'pending') {
        return (
            <li>
                <Pending reviewCount={reviewCount} />
            </li>
        );
    }

    if (message.status === 'failed') {
        return (
            <li
                data-testid="answer-failed"
                className="rounded-xl border border-destructive/30 bg-destructive-soft p-3 text-sm break-words text-destructive"
            >
                {message.content}
            </li>
        );
    }

    if (message.outcome === 'declined') {
        return (
            <li
                data-testid="decline"
                className="rounded-xl border border-dashed border-border bg-muted p-3 text-sm text-foreground/80"
            >
                <span className="mb-1 inline-flex rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-foreground/80">
                    Outside these reviews
                    {message.decline_label !== null &&
                        ` · ${message.decline_label}`}
                </span>
                <AnswerMarkdown
                    text={message.content}
                    onCite={onCite}
                    citable={() => false}
                />
            </li>
        );
    }

    return (
        <li
            data-testid="answer"
            className="rounded-xl border border-border bg-card p-3 text-sm text-foreground"
        >
            <AnswerMarkdown
                text={message.content}
                onCite={onCite}
                citable={citable}
            />
        </li>
    );
}

export default function ChatPanel({
    subject,
    conversation,
    questionMaxChars,
    ingesting,
}: {
    subject: Subject;
    conversation: Conversation | null;
    questionMaxChars: number;
    ingesting: boolean;
}) {
    const [question, setQuestion] = useState('');
    const [openReview, setOpenReview] = useState<number | null>(null);
    const [saved, setSaved] = useState<SavedConversation[]>([]);
    const endRef = useRef<HTMLDivElement>(null);
    const messages = conversation?.messages ?? [];
    const lastId = messages.at(-1)?.id;
    const lastStatus = messages.at(-1)?.status;
    const pending = conversation?.pending ?? false;
    const noReviews = subject.review_count === 0;
    const blocked = noReviews || ingesting;
    const firstQuestion = messages.find((m) => m.role === 'user')?.content;

    useEffect(() => {
        if (conversation !== null && firstQuestion !== undefined) {
            rememberConversation(subject.id, {
                uuid: conversation.uuid,
                question: firstQuestion,
                at: conversation.created_at ?? new Date().toISOString(),
            });
        }

        setSaved(
            savedConversations(subject.id).filter(
                (item) => item.uuid !== conversation?.uuid,
            ),
        );
    }, [subject.id, conversation, firstQuestion]);

    useEffect(() => {
        if (lastId !== undefined) {
            endRef.current?.scrollIntoView({ block: 'nearest' });
        }
    }, [lastId, lastStatus]);

    const action =
        conversation === null
            ? ConversationController.store.form(subject.id)
            : MessageController.store.form({
                  subject: subject.id,
                  conversation: conversation.uuid,
              });
    const reviews = conversation?.reviews ?? {};
    const review =
        openReview === null ? null : (reviews[String(openReview)] ?? null);
    const nearLimit = question.length >= questionMaxChars * 0.8;

    return (
        <section
            data-testid="chat-panel"
            aria-label="Ask about these reviews"
            className="flex min-w-0 flex-col gap-3"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-semibold">Ask about these reviews</h2>
                {conversation !== null && (
                    <Link
                        href={SubjectController.show(subject.id)}
                        className="inline-flex min-h-11 items-center text-sm text-link hover:underline"
                    >
                        New conversation
                    </Link>
                )}
            </div>

            {conversation === null && (
                <p className="text-sm text-muted-foreground">
                    Answers come only from the{' '}
                    {formatNumber(subject.review_count)} App Store reviews
                    ingested here ({subject.locale_name}), and cite them.
                    Questions about other platforms, competitors’ data or
                    anything else are declined.
                </p>
            )}

            {saved.length > 0 && (
                <details className="text-sm">
                    <summary className="flex min-h-11 cursor-pointer items-center text-muted-foreground">
                        Your conversations ({saved.length})
                    </summary>
                    <ul className="mt-1 flex flex-col">
                        {saved.slice(0, 10).map((item) => (
                            <li key={item.uuid}>
                                <Link
                                    href={SubjectController.conversation({
                                        subject: subject.id,
                                        conversation: item.uuid,
                                    })}
                                    className="flex min-h-11 flex-col justify-center rounded-lg px-2 hover:bg-accent"
                                >
                                    <span className="line-clamp-1 break-all">
                                        {item.question}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {formatDateTime(item.at)}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </details>
            )}

            {messages.length > 0 && (
                <ol data-testid="messages" className="flex flex-col gap-3">
                    {messages.map((message) => (
                        <Message
                            key={message.id}
                            message={message}
                            reviewCount={subject.review_count}
                            onCite={setOpenReview}
                            citable={(id) => reviews[String(id)] !== undefined}
                        />
                    ))}
                </ol>
            )}
            <div ref={endRef} />

            <Form
                {...action}
                options={{ preserveScroll: true }}
                onSuccess={() => setQuestion('')}
                data-testid="ask-form"
                className="sticky bottom-0 z-10 -mx-4 border-t border-border bg-background/95 px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur md:-mx-6 md:px-6 lg:mx-0 lg:px-0 lg:pb-1"
            >
                {({ processing, errors }) => (
                    <>
                        <label htmlFor="question" className="sr-only">
                            Your question
                        </label>
                        <div className="flex items-end gap-2">
                            <textarea
                                id="question"
                                name="question"
                                rows={2}
                                value={question}
                                maxLength={questionMaxChars}
                                disabled={blocked}
                                onChange={(event) =>
                                    setQuestion(event.target.value)
                                }
                                onKeyDown={(event) => {
                                    if (
                                        event.key === 'Enter' &&
                                        !event.shiftKey &&
                                        !event.nativeEvent.isComposing
                                    ) {
                                        event.preventDefault();
                                        event.currentTarget.form?.requestSubmit();
                                    }
                                }}
                                placeholder={
                                    noReviews
                                        ? 'No reviews to ask about yet'
                                        : 'Ask about these reviews…'
                                }
                                aria-invalid={errors.question !== undefined}
                                aria-describedby="question-help"
                                className="field-sizing-content max-h-40 min-h-11 min-w-0 flex-1 resize-none rounded-lg border border-border bg-card px-3 py-2 text-base break-words focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none disabled:opacity-60 md:text-sm"
                            />
                            <button
                                type="submit"
                                disabled={
                                    processing ||
                                    pending ||
                                    blocked ||
                                    question.trim() === ''
                                }
                                className="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-lg bg-primary px-4 font-medium text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none disabled:opacity-60"
                            >
                                {processing ? 'Sending…' : 'Ask'}
                            </button>
                        </div>
                        <div
                            id="question-help"
                            className="mt-1 flex min-h-5 justify-between gap-2 text-xs"
                        >
                            <span
                                className="text-destructive"
                                role={
                                    errors.question !== undefined
                                        ? 'alert'
                                        : undefined
                                }
                            >
                                {errors.question ??
                                    (ingesting
                                        ? 'Reviews are still being ingested.'
                                        : '')}
                            </span>
                            {nearLimit && (
                                <span
                                    data-testid="char-count"
                                    className={cn(
                                        'shrink-0 text-muted-foreground tabular-nums',
                                        question.length >= questionMaxChars &&
                                            'text-amber-700 dark:text-amber-400',
                                    )}
                                >
                                    {question.length}/{questionMaxChars}
                                </span>
                            )}
                        </div>
                    </>
                )}
            </Form>

            <ReviewSheet review={review} onClose={() => setOpenReview(null)} />
        </section>
    );
}
