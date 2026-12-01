import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import LensShell from '@/layouts/lens-shell';
import { formatNumber } from '@/lib/format';
import type { Usage } from '@/types';

const PURPOSES: Record<string, string> = {
    answer: 'Answers',
    scope_check: 'Scope checks',
    themes: 'Themes',
    eval: 'Eval',
};

function usd(value: number | null, digits = 4): string {
    return value === null ? '–' : `$${value.toFixed(digits)}`;
}

function calls(count: number): string {
    return `${formatNumber(count)} ${count === 1 ? 'call' : 'calls'}`;
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-xl border border-border bg-card p-4">
            <div className="text-sm text-muted-foreground">{label}</div>
            <div
                className="mt-1 text-2xl font-semibold break-words tabular-nums"
                data-testid={`stat-${label}`}
            >
                {value}
            </div>
        </div>
    );
}

export default function UsagePage({ usage }: { usage: Usage }) {
    const purposes = usage.by_purpose.map((row) => row.purpose);

    return (
        <>
            <Head title="Admin: AI usage and costs" />
            <h1 className="text-xl font-semibold tracking-tight md:text-2xl">
                Admin: AI usage and costs
            </h1>
            <p className="mt-1 text-sm text-muted-foreground">
                Every Claude request is logged with its tokens and cost. Totals
                only; prompts and answers aren’t shown here.
            </p>

            <div className="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <Stat label="Total spend" value={usd(usage.totals.cost)} />
                <Stat
                    label="Claude calls"
                    value={formatNumber(usage.totals.calls)}
                />
                <Stat
                    label="Average per question"
                    value={usd(usage.questions.average_cost)}
                />
                <Stat
                    label="Today (UTC)"
                    value={`${usd(usage.today.spent, 2)} of ${usd(usage.today.cap, 2)}`}
                />
            </div>

            <h2 className="mt-8 font-semibold">By purpose</h2>
            <ul
                className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
                data-testid="by-purpose"
            >
                {usage.by_purpose.map((row) => (
                    <li
                        key={row.purpose}
                        className="rounded-xl border border-border bg-card p-4 text-sm"
                    >
                        <div className="font-medium">
                            {PURPOSES[row.purpose] ?? row.purpose}
                        </div>
                        <div className="mt-1 text-muted-foreground tabular-nums">
                            {calls(row.calls)} · {usd(row.cost)}
                        </div>
                    </li>
                ))}
            </ul>

            <h2 className="mt-8 font-semibold">
                By day (last {usage.days} days, UTC)
            </h2>
            {usage.by_day.length === 0 ? (
                <p className="mt-3 text-sm text-muted-foreground">
                    No Claude calls yet.
                </p>
            ) : (
                <>
                    <ul
                        className="mt-3 flex flex-col gap-3 md:hidden"
                        data-testid="by-day-cards"
                    >
                        {usage.by_day.map((day) => (
                            <li
                                key={day.day}
                                className="rounded-xl border border-border bg-card p-4 text-sm"
                            >
                                <div className="flex justify-between gap-2 font-medium">
                                    <span>{day.day}</span>
                                    <span className="tabular-nums">
                                        {usd(day.cost)}
                                    </span>
                                </div>
                                <div className="mt-1 text-muted-foreground">
                                    {calls(day.calls)}
                                </div>
                                <dl className="mt-2 grid grid-cols-2 gap-x-3 gap-y-1">
                                    {purposes.map((purpose) => (
                                        <div
                                            key={purpose}
                                            className="flex justify-between gap-2"
                                        >
                                            <dt className="text-muted-foreground">
                                                {PURPOSES[purpose] ?? purpose}
                                            </dt>
                                            <dd className="tabular-nums">
                                                {usd(
                                                    day.by_purpose[purpose] ??
                                                        0,
                                                )}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            </li>
                        ))}
                    </ul>
                    <table
                        className="mt-3 hidden w-full text-left text-sm md:table"
                        data-testid="by-day-table"
                    >
                        <thead className="text-muted-foreground">
                            <tr className="border-b border-border">
                                <th className="py-2 pr-3 font-medium">Day</th>
                                <th className="py-2 pr-3 font-medium">Calls</th>
                                {purposes.map((purpose) => (
                                    <th
                                        key={purpose}
                                        className="py-2 pr-3 font-medium"
                                    >
                                        {PURPOSES[purpose] ?? purpose}
                                    </th>
                                ))}
                                <th className="py-2 font-medium">Total</th>
                            </tr>
                        </thead>
                        <tbody className="tabular-nums">
                            {usage.by_day.map((day) => (
                                <tr
                                    key={day.day}
                                    className="border-b border-line-soft"
                                >
                                    <td className="py-2 pr-3">{day.day}</td>
                                    <td className="py-2 pr-3">
                                        {formatNumber(day.calls)}
                                    </td>
                                    {purposes.map((purpose) => (
                                        <td key={purpose} className="py-2 pr-3">
                                            {usd(day.by_purpose[purpose] ?? 0)}
                                        </td>
                                    ))}
                                    <td className="py-2 font-medium">
                                        {usd(day.cost)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </>
            )}
        </>
    );
}

UsagePage.layout = (page: ReactNode) => <LensShell>{page}</LensShell>;
