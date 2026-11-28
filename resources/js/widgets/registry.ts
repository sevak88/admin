import type { Component } from 'vue';
import ActionsWidget from '@/widgets/ActionsWidget.vue';
import BreakdownWidget from '@/widgets/BreakdownWidget.vue';
import MetricWidget from '@/widgets/MetricWidget.vue';
import NoteWidget from '@/widgets/NoteWidget.vue';
import ProgressWidget from '@/widgets/ProgressWidget.vue';
import RecordsWidget from '@/widgets/RecordsWidget.vue';
import TableWidget from '@/widgets/TableWidget.vue';
import TrendWidget from '@/widgets/TrendWidget.vue';

const widgets = new Map<string, Component>();

/**
 * Register the Vue component that renders a widget type. Registering a core name replaces it.
 */
export function registerWidget(name: string, component: Component): void {
    widgets.set(name, component);
}

/**
 * Unknown components resolve to null, so the dashboard can show a notice instead of a blank card.
 */
export function resolveWidget(name: string): Component | null {
    return widgets.get(name) ?? null;
}

registerWidget('metric', MetricWidget);
registerWidget('trend', TrendWidget);
registerWidget('breakdown', BreakdownWidget);
registerWidget('records', RecordsWidget);
registerWidget('progress', ProgressWidget);
registerWidget('table', TableWidget);
registerWidget('note', NoteWidget);
registerWidget('actions', ActionsWidget);
