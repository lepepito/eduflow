/** Le sous-ensemble d'OpenAPI 3.1 utilisé par docs/openapi.json. */
export type Schema = {
    $ref?: string;
    type?: string | string[];
    description?: string;
    properties?: Record<string, Schema>;
    required?: string[];
    items?: Schema;
    allOf?: Schema[];
    oneOf?: Schema[];
    enum?: string[];
    const?: string;
    format?: string;
    default?: unknown;
    examples?: unknown[];
    additionalProperties?: Schema;
};
export type Parameter = {
    $ref?: string;
    name: string;
    in: string;
    required?: boolean;
    description?: string;
    schema: Schema;
};
type Content = { content?: Record<string, { schema: Schema; example?: unknown }>; description: string };
export type Operation = {
    tags: string[];
    operationId: string;
    summary: string;
    description?: string;
    parameters?: Parameter[];
    requestBody?: Content;
    responses: Record<string, Content & { $ref?: string }>;
    security?: [];
};
export type Spec = {
    info: { title: string; version: string; description: string };
    tags: { name: string; description: string }[];
    paths: Record<string, Record<string, Operation>>;
    components: Record<string, Record<string, unknown>>;
};
export type Endpoint = Operation & { method: string; path: string };

/** Suit une référence `#/components/…`. */
export function resolve<T extends { $ref?: string }>(spec: Spec, item: T): T {
    if (!item.$ref) {
        return item;
    }

    const [, , group, name] = item.$ref.split('/');

    return resolve(spec, spec.components[group][name] as T);
}

/** Les propriétés d'un schéma, celles de ses `allOf` comprises. */
export function properties(spec: Spec, schema: Schema): [string, Schema, boolean][] {
    const whole = resolve(spec, schema);

    return [
        ...(whole.allOf ?? []).flatMap((part) => properties(spec, part)),
        ...Object.entries(whole.properties ?? {}).map(([name, property]): [string, Schema, boolean] => [
            name,
            property,
            whole.required?.includes(name) ?? false,
        ]),
    ];
}

/** « entier ou nul », « liste de Course » : le type d'une valeur, en mots. */
export function typeName(schema: Schema): string {
    if (schema.$ref) {
        return schema.$ref.split('/').at(-1)!;
    }

    if (schema.oneOf) {
        return schema.oneOf.map((part) => typeName(part)).join(' | ');
    }

    if (schema.enum) {
        return schema.enum.join(' | ');
    }

    const types = [schema.type ?? 'object'].flat();

    return types
        .map((type) =>
            type === 'array' && schema.items
                ? `${typeName(schema.items)}[]`
                : type === 'string' && schema.format
                  ? schema.format
                  : type,
        )
        .join(' | ');
}

/** Un exemple de réponse, construit à partir du schéma. */
export function example(spec: Spec, schema: Schema, depth = 0): unknown {
    const whole = resolve(spec, schema);

    if (whole.examples) {
        return whole.examples[0];
    }

    if (whole.const ?? whole.enum) {
        return whole.const ?? whole.enum![0];
    }

    if (whole.oneOf) {
        return example(spec, whole.oneOf[0], depth);
    }

    if (whole.properties || whole.allOf) {
        return depth > 5
            ? {}
            : Object.fromEntries(
                  properties(spec, whole).map(([name, property]) => [name, example(spec, property, depth + 1)]),
              );
    }

    switch ([whole.type ?? 'object'].flat()[0]) {
        case 'array':
            return whole.items ? [example(spec, whole.items, depth + 1)] : [];
        case 'integer':
            return 1;
        case 'number':
            return 14.5;
        case 'boolean':
            return true;
        case 'string':
            return (
                {
                    'date-time': '2026-12-22T09:30:00+01:00',
                    uuid: '9e792981-31dd-44eb-9331-48219f8e3b2d',
                    email: 'apprenant@eduflow.test',
                    uri: 'https://…',
                }[whole.format ?? ''] ?? '…'
            );
        default:
            return {};
    }
}

/** La requête telle qu'on la taperait dans un terminal. */
export function curl(server: string, endpoint: Endpoint): string {
    const body = endpoint.requestBody?.content?.['application/json']?.example;

    return [
        `curl${endpoint.method === 'get' ? '' : ` -X ${endpoint.method.toUpperCase()}`} "${server}${endpoint.path}"`,
        ...(endpoint.security ? [] : ['  -H "Authorization: Bearer $JETON"']),
        ...(body ? ['  -H "Content-Type: application/json"', `  -d '${JSON.stringify(body)}'`] : []),
    ].join(' \\\n');
}
