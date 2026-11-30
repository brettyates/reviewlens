import { Bar, BarChart, LabelList, XAxis, YAxis } from 'recharts';
import type { ChartConfig } from '@/components/ui/chart';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import { formatNumber } from '@/lib/format';
import type { Summary } from '@/types';

const config = {
    count: { label: 'Reviews', color: 'var(--color-amber-500)' },
} satisfies ChartConfig;

export default function RatingDistributionChart({
    distribution,
}: {
    distribution: Summary['distribution'];
}) {
    // Five stars first, as app stores show it.
    const data = [...distribution]
        .reverse()
        .map((row) => ({ ...row, stars: `${row.rating}★` }));

    return (
        <section
            aria-labelledby="distribution-heading"
            className="min-w-0 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900"
        >
            <h2 id="distribution-heading" className="font-semibold">
                Star ratings
            </h2>
            <ChartContainer
                config={config}
                data-testid="distribution-chart"
                className="mt-3 aspect-auto h-48 w-full"
            >
                <BarChart
                    accessibilityLayer
                    data={data}
                    layout="vertical"
                    margin={{ left: 0, right: 40, top: 0, bottom: 0 }}
                >
                    <YAxis
                        dataKey="stars"
                        type="category"
                        tickLine={false}
                        axisLine={false}
                        width={32}
                    />
                    <XAxis type="number" dataKey="count" hide />
                    <ChartTooltip
                        cursor={false}
                        content={<ChartTooltipContent hideLabel />}
                    />
                    <Bar
                        dataKey="count"
                        fill="var(--color-count)"
                        radius={4}
                        minPointSize={2}
                        isAnimationActive={false}
                    >
                        <LabelList
                            dataKey="count"
                            position="right"
                            className="fill-foreground"
                            formatter={(value) =>
                                typeof value === 'number'
                                    ? formatNumber(value)
                                    : value
                            }
                        />
                    </Bar>
                </BarChart>
            </ChartContainer>
        </section>
    );
}
