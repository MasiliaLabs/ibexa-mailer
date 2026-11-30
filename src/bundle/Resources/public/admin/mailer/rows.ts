import type { ProviderDto, ScopeDto } from './types';

/** The name of a scope: the site, or the default one. */
export function scopeName(scope: ScopeDto, defaultLabel: string): string {
    return scope.scope === '' ? defaultLabel : (scope.name ?? scope.scope);
}

/** The label of a provider; the key itself for a provider the page does not know (the scheme of the DSN of the project, for one). */
export function providerLabel(providers: readonly ProviderDto[], key: string | null): string {
    if (key === null) {
        return '';
    }

    return providers.find((provider) => provider.key === key)?.label ?? key;
}

/** `own` the site has its transport, `disabled` it has one that is off, `default` it uses the default one, `fallback` the DSN of the project. */
export type RowState = 'own' | 'disabled' | 'default' | 'fallback';

export function stateOf(scope: ScopeDto): RowState {
    if (scope.transport !== null && !scope.transport.enabled) {
        return 'disabled';
    }
    switch (scope.status.source) {
        case 'site':
            return 'own';
        case 'default':
            // the default scope using the default transport is using its own
            return scope.scope === '' ? 'own' : 'default';
        default:
            return 'fallback';
    }
}

/** The design system's tag type of a state. */
export function tagType(state: RowState): 'success' | 'info' | 'warning' | 'neutral' {
    return { own: 'success', default: 'info', fallback: 'warning', disabled: 'neutral' }[state] as 'success' | 'info' | 'warning' | 'neutral';
}
