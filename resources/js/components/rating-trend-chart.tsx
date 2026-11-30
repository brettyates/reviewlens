import { CartesianGrid, Line, LineChart, XAxis, YAxis } from 'recharts';
import type { ChartConfig } from '@/components/ui/chart';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { Summary, TrendBucket } from '@/types';

const config = {
    average: { label: 'Average rating', color: 'var(--color-blue-600)' },
} satisfies ChartConfig;

const bucketLabels: Record<TrendBucket, string> = {
    day: 'by day',
    week: 'by week',
    month: 'by month',
};

function formatPeriod(period: string, bucket: TrendBucket): string {
    const date = new Date(`${period}T00:00:00Z`);

    if (bucket === 'month') {
        return date.toLocaleDateString(undefined, {
            month: 'short',
            year: '2-digit',
            timeZone: 'UTC',
        });
    }

    return date.toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        timeZone: 'UTC',
    });
}

export default function RatingTrendChart({
    trend,
}: {
    trend: Summary['trend'];
}) {
    const data = trend.points.map((point) => ({
        ...point,
        label:
            trend.bucket === 'week'
                ? `Week of ${formatPeriod(point.period, 'week')}`
                : formatPeriod(point.period, trend.bucket),
        tick: formatPeriod(point.period, trend.bucket),
    }));

    return (
        <section
            aria-labelledby="trend-heading"
            className="min-w-0 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900"
        >
            <h2 id="trend-heading" className="font-semibold">
                Average rating{' '}
                <span data-testid="trend-bucket">
                    {bucketLabels[trend.bucket]}
                </span>
            </h2>
            {data.length === 0 ? (
                <p className="mt-3 text-sm text-zinc-600 dark:text-zinc-400">
                    No reviews yet.
                </p>
            ) : (
                <ChartContainer
                    config={config}
                    data-testid="trend-chart"
                    className="mt-3 aspect-auto h-48 w-full"
                >
                    <LineChart
                        accessibilityLayer
                        data={data}
                        margin={{ left: 0, right: 12, top: 8, bottom: 0 }}
                    >
                        <CartesianGrid vertical={false} />
                        <XAxis
                            dataKey="tick"
                            tickLine={false}
                            axisLine={false}
                            minTickGap={28}
                            interval="preserveStartEnd"
                        />
                        <YAxis
                            domain={[1, 5]}
                            ticks={[1, 2, 3, 4, 5]}
                            tickLine={false}
                            axisLine={false}
                            width={24}
                        />
                        <ChartTooltip
                            trigger="click"
                            content={
                                <ChartTooltipContent
                                    labelKey="label"
                                    nameKey="average"
                                />
                            }
                        />
                        <Line
                            dataKey="average"
                            type="linear"
                            stroke="var(--color-average)"
                            strokeWidth={2}
                            dot={{ r: 3, fill: 'var(--color-average)' }}
                            activeDot={{ r: 6 }}
                            isAnimationActive={false}
                        />
                    </LineChart>
                </ChartContainer>
            )}
        </section>
    );
}
