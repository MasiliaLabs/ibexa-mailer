import assert from 'node:assert/strict';
import { test } from 'node:test';

import { providerLabel, scopeName, stateOf, tagType } from './rows.ts';
import type { ScopeDto, TransportDto } from './types.ts';

const transport = (enabled = true): TransportDto => ({ provider: 'smtp', variant: 'smtp', options: {}, secretsSet: [], enabled, updatedAt: null });
const scope = (over: Partial<ScopeDto>): ScopeDto => ({ scope: 'acme', segment: 'acme', name: 'Acme', email: null, transport: null, status: { source: 'fallback', provider: 'smtp', reason: null }, ...over });

test('a scope is named by its site, or as the default one', () => {
    assert.equal(scopeName(scope({}), 'Default'), 'Acme');
    assert.equal(scopeName(scope({ name: null }), 'Default'), 'acme');
    assert.equal(scopeName(scope({ scope: '', segment: '_default', name: null }), 'Default'), 'Default');
});

test('a provider is shown by its label, or by what it is called when it is not known', () => {
    assert.equal(providerLabel([{ key: 'smtp', label: 'SMTP', package: '', installed: true, variants: {}, fields: [] }], 'smtp'), 'SMTP');
    assert.equal(providerLabel([], 'smtps'), 'smtps');
    assert.equal(providerLabel([], null), '');
});

test('the state says where the mail of a scope really goes', () => {
    assert.equal(stateOf(scope({ transport: transport(), status: { source: 'site', provider: 'smtp', reason: null } })), 'own');
    assert.equal(stateOf(scope({ transport: transport(false), status: { source: 'default', provider: 'smtp', reason: 'x' } })), 'disabled');
    assert.equal(stateOf(scope({ status: { source: 'default', provider: 'smtp', reason: 'x' } })), 'default');
    assert.equal(stateOf(scope({})), 'fallback');
    // the default scope using the default transport is its own transport
    assert.equal(stateOf(scope({ scope: '', segment: '_default', transport: transport(), status: { source: 'default', provider: 'smtp', reason: null } })), 'own');
});

test('each state has its tag', () => {
    assert.deepEqual((['own', 'default', 'fallback', 'disabled'] as const).map(tagType), ['success', 'info', 'warning', 'neutral']);
});
