import type { FieldCondition, FieldDefinition, ResourceDefinition, ResourceLayoutNode } from '@/types';

/**
 * A node ready to draw: fields are resolved, and everything hidden is left out.
 *
 * `id` is its place in the definition, so a node keeps its inputs when one before it shows or hides.
 */
export type LayoutNode = { id: string } & (
    | { type: 'field'; field: FieldDefinition }
    | { type: 'section'; key: string; label: string; description: string | null; collapsible: boolean; collapsed: boolean; items: LayoutNode[] }
    | { type: 'columns'; columns: number; items: LayoutNode[] }
    | { type: 'heading'; label: string; description: string | null }
    | { type: 'note'; text: string; tone: string }
);

/**
 * The fields inside some nodes, in order.
 */
export function layoutFields(nodes: readonly LayoutNode[]): FieldDefinition[] {
    return nodes.flatMap((node) => {
        if (node.type === 'field') {
            return [node.field];
        }

        return 'items' in node ? layoutFields(node.items) : [];
    });
}

function holdsFields(nodes: readonly ResourceLayoutNode[]): boolean {
    return nodes.some((node) => node.type === 'field' || holdsFields(node.items ?? []));
}

/**
 * Keep the nodes that show: fields among `fields`, and elements whose condition passes. A section or
 * columns whose fields are all hidden goes with them, while a section of only notes stays.
 */
function resolveNodes(
    nodes: readonly ResourceLayoutNode[],
    fields: ReadonlyMap<string, FieldDefinition>,
    passes: (condition: FieldCondition) => boolean,
    path = '',
): LayoutNode[] {
    return nodes.flatMap((node, index): LayoutNode[] => {
        const id = `${path}${index}`;

        if (node.type === 'field') {
            const field = fields.get(node.attribute ?? '');

            return field ? [{ id, type: 'field', field }] : [];
        }

        if (node.show_when && !passes(node.show_when)) {
            return [];
        }

        const label = node.label ?? '';
        const description = node.description ?? null;

        if (node.type === 'heading') {
            return [{ id, type: 'heading', label, description }];
        }

        if (node.type === 'note') {
            return [{ id, type: 'note', text: node.text ?? '', tone: node.tone ?? 'info' }];
        }

        const items = resolveNodes(node.items ?? [], fields, passes, `${id}.`);

        if (items.length === 0 || (holdsFields(node.items ?? []) && layoutFields(items).length === 0)) {
            return [];
        }

        return node.type === 'columns'
            ? [{ id, type: 'columns', columns: node.columns ?? 2, items }]
            : [{ id, type: 'section', key: node.key ?? label, label, description, collapsible: node.collapsible === true, collapsed: node.collapsed === true, items }];
    });
}

/**
 * The nodes of a tab that show, or of the whole form without a tab key. A resource without a layout gives its fields in order.
 */
export function layoutNodes(
    resource: Pick<ResourceDefinition, 'fields' | 'layout'>,
    fields: readonly FieldDefinition[],
    passes: (condition: FieldCondition) => boolean,
    tab?: string | null,
): LayoutNode[] {
    const nodes: ResourceLayoutNode[] = resource.layout ?? resource.fields.map((field) => ({ type: 'field', attribute: field.attribute, tab: field.tab }));

    return resolveNodes(
        tab === undefined ? nodes : nodes.filter((node) => (node.tab ?? null) === tab),
        new Map(fields.map((field) => [field.attribute, field])),
        passes,
    );
}

/** The most columns a resource's form has anywhere, or 1. */
export function widestColumns(nodes: readonly ResourceLayoutNode[]): number {
    return Math.max(1, ...nodes.map((node) => Math.max(node.type === 'columns' ? (node.columns ?? 2) : 1, widestColumns(node.items ?? []))));
}
