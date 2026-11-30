import type { FieldDto, ProviderDto, TransportBody, TransportDto } from './types';

/** What is typed in the form of a transport. A secret that is not typed is not here: the server keeps the one it has. */
export interface Draft {
    provider: string;
    variant: string;
    /** The values of the fields that are not secret, by key of field */
    values: Record<string, string>;
    /** The secrets typed in this form, by key of field */
    secrets: Record<string, string>;
    enabled: boolean;
}

/** `required`: the field is empty; `number`: it is not a whole number. */
export type FieldError = 'required' | 'number';

export function firstVariant(provider: ProviderDto): string {
    return Object.keys(provider.variants)[0] ?? '';
}

/** The fields the variant of a provider asks for. */
export function fieldsOf(provider: ProviderDto, variant: string): FieldDto[] {
    return provider.fields.filter((field) => field.variants.length === 0 || field.variants.includes(variant));
}

/** The form of a scope that has no transport yet: the first provider that can be used (SMTP). */
export function emptyDraft(providers: readonly ProviderDto[]): Draft {
    const provider = providers.find((candidate) => candidate.installed) ?? providers[0];

    return { provider: provider?.key ?? '', variant: provider === undefined ? '' : firstVariant(provider), values: {}, secrets: {}, enabled: true };
}

export function draftOf(transport: TransportDto): Draft {
    return { provider: transport.provider, variant: transport.variant, values: { ...transport.options }, secrets: {}, enabled: transport.enabled };
}

/** Another provider: its own first variant, and nothing of the values of the previous one (a field of the same name is not the same thing). */
export function withProvider(draft: Draft, provider: ProviderDto): Draft {
    return { ...draft, provider: provider.key, variant: firstVariant(provider), values: {}, secrets: {} };
}

/** What a field shows: what was typed, else the default of the field. */
export function valueOf(draft: Draft, field: FieldDto): string {
    return field.secret ? (draft.secrets[field.key] ?? '') : (draft.values[field.key] ?? field.default ?? '');
}

/** A switch is on for the values the transports read as true. */
export function isOn(value: string): boolean {
    return ['1', 'true', 'on', 'yes'].includes(value.toLowerCase());
}

/** The secrets that are set on the server for this provider (what leaving a field empty keeps). */
function savedSecrets(draft: Draft, saved: TransportDto | null): readonly string[] {
    return saved !== null && saved.provider === draft.provider ? saved.secretsSet : [];
}

/** What is wrong with the form, by key of field: the server checks it again, this only saves a round trip. */
export function validate(draft: Draft, provider: ProviderDto, saved: TransportDto | null): Record<string, FieldError> {
    const errors: Record<string, FieldError> = {};
    for (const field of fieldsOf(provider, draft.variant)) {
        const value = valueOf(draft, field).trim();
        if (value === '') {
            if (field.required && !(field.secret && savedSecrets(draft, saved).includes(field.key))) {
                errors[field.key] = 'required';
            }
        } else if (field.type === 'number' && !/^\d{1,9}$/.test(value)) {
            errors[field.key] = 'number';
        }
    }

    return errors;
}

/** The body of the request: only the fields of the variant, only what was filled, and the secrets that were typed. */
export function bodyOf(draft: Draft, provider: ProviderDto): TransportBody {
    const options: Record<string, string> = {};
    const secrets: Record<string, string> = {};
    for (const field of fieldsOf(provider, draft.variant)) {
        const value = valueOf(draft, field);
        if (field.secret) {
            if (value !== '') {
                secrets[field.key] = value;
            }
        } else if (draft.values[field.key] !== undefined && value.trim() !== '') {
            options[field.key] = value.trim();
        }
    }

    return { provider: draft.provider, variant: draft.variant, options, secrets, enabled: draft.enabled };
}

/** The problems of the server by key of field: its paths are the key ("host"), or the key under the part of the body ("options.host"). */
export function errorsOfProblems(problems: readonly { path: string; message: string }[]): Record<string, string> {
    const errors: Record<string, string> = {};
    for (const problem of problems) {
        const key = problem.path.replace(/^(options|secrets)\./, '');
        errors[key] ??= problem.message;
    }

    return errors;
}

/** The command that installs the bridge of a provider, or null for one that needs nothing. */
export function composerCommand(provider: ProviderDto): string | null {
    return provider.installed || provider.package === '' ? null : `composer require ${provider.package}`;
}
