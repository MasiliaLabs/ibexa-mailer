import assert from 'node:assert/strict';
import { test } from 'node:test';

import { bodyOf, composerCommand, draftOf, emptyDraft, errorsOfProblems, fieldsOf, isOn, valueOf, validate, withProvider } from './form.ts';
import type { ProviderDto, TransportDto } from './types.ts';

const smtp: ProviderDto = {
    key: 'smtp',
    label: 'SMTP',
    package: '',
    installed: true,
    variants: { smtp: 'smtp', smtps: 'smtps' },
    fields: [
        { key: 'host', role: 'host', type: 'text', secret: false, required: true, variants: [], default: null },
        { key: 'port', role: 'port', type: 'number', secret: false, required: false, variants: [], default: null },
        { key: 'username', role: 'user', type: 'text', secret: false, required: false, variants: [], default: null },
        { key: 'password', role: 'password', type: 'text', secret: true, required: false, variants: [], default: null },
        { key: 'verify_peer', role: 'option', type: 'bool', secret: false, required: false, variants: [], default: '1' },
    ],
};

const brevo: ProviderDto = {
    key: 'brevo',
    label: 'Brevo',
    package: 'symfony/brevo-mailer',
    installed: false,
    variants: { api: 'brevo+api', smtp: 'brevo+smtp' },
    fields: [
        { key: 'api_key', role: 'user', type: 'text', secret: true, required: true, variants: ['api'], default: null },
        { key: 'smtp_username', role: 'user', type: 'text', secret: false, required: true, variants: ['smtp'], default: null },
        { key: 'smtp_password', role: 'password', type: 'text', secret: true, required: true, variants: ['smtp'], default: null },
    ],
};

const saved = (over: Partial<TransportDto> = {}): TransportDto => ({ provider: 'brevo', variant: 'api', options: {}, secretsSet: ['api_key'], enabled: true, updatedAt: null, ...over });

test('a new form starts on the first provider that is installed, with its first variant', () => {
    assert.deepEqual(emptyDraft([brevo, smtp]), { provider: 'smtp', variant: 'smtp', values: {}, secrets: {}, enabled: true });
    assert.equal(emptyDraft([]).provider, '');
});

test('the fields of a variant are the ones that have no variant and the ones of that variant', () => {
    assert.deepEqual(fieldsOf(brevo, 'api').map((f) => f.key), ['api_key']);
    assert.deepEqual(fieldsOf(brevo, 'smtp').map((f) => f.key), ['smtp_username', 'smtp_password']);
    assert.equal(fieldsOf(smtp, 'smtps').length, 5);
});

test('changing the provider keeps nothing of the values of the previous one', () => {
    const draft = { ...draftOf(saved({ provider: 'smtp', variant: 'smtp', options: { host: 'h' } })), secrets: { password: 'p' } };

    assert.deepEqual(withProvider(draft, brevo), { provider: 'brevo', variant: 'api', values: {}, secrets: {}, enabled: true });
});

test('a field shows what was typed, else its default; a secret shows only what was typed', () => {
    const draft = emptyDraft([smtp]);
    const [host, , , password, verify] = smtp.fields;

    assert.equal(valueOf(draft, verify), '1');
    assert.equal(valueOf({ ...draft, values: { verify_peer: '0' } }, verify), '0');
    assert.equal(valueOf(draft, host), '');
    assert.equal(valueOf({ ...draft, secrets: { password: 'x' } }, password), 'x');
    assert.equal(isOn('1'), true);
    assert.equal(isOn('false'), false);
});

test('what is required and what is a number are checked, by field of the variant only', () => {
    const draft = { ...emptyDraft([smtp]), values: { port: '25a' } };

    assert.deepEqual(validate(draft, smtp, null), { host: 'required', port: 'number' });
    assert.deepEqual(validate({ ...draft, values: { host: 'h', port: '587' } }, smtp, null), {});
    assert.deepEqual(validate({ provider: 'brevo', variant: 'api', values: {}, secrets: {}, enabled: true }, brevo, null), { api_key: 'required' });
});

test('a secret that is set on the server may be left empty, but only for the same provider and the same field', () => {
    const draft = draftOf(saved());

    assert.deepEqual(validate(draft, brevo, saved()), {});
    assert.deepEqual(validate(draft, brevo, saved({ secretsSet: [] })), { api_key: 'required' });
    assert.deepEqual(validate(draft, brevo, saved({ provider: 'smtp' })), { api_key: 'required' });
    assert.deepEqual(validate({ ...draft, variant: 'smtp', values: { smtp_username: 'u' } }, brevo, saved()), { smtp_password: 'required' });
});

test('the body holds the fields of the variant that were filled, and the secrets that were typed', () => {
    const draft = {
        provider: 'brevo',
        variant: 'smtp',
        values: { smtp_username: ' me ', api_key: 'ignored', unknown: 'x' },
        secrets: { smtp_password: 'p', api_key: 'not of this variant' },
        enabled: false,
    };

    assert.deepEqual(bodyOf(draft, brevo), { provider: 'brevo', variant: 'smtp', options: { smtp_username: 'me' }, secrets: { smtp_password: 'p' }, enabled: false });
});

test('a default that was not touched is not sent, and one that was changed is', () => {
    const draft = emptyDraft([smtp]);

    assert.deepEqual(bodyOf({ ...draft, values: { host: 'h' } }, smtp).options, { host: 'h' });
    assert.deepEqual(bodyOf({ ...draft, values: { host: 'h', verify_peer: '0' } }, smtp).options, { host: 'h', verify_peer: '0' });
});

test('the problems of the server are by key of field, whether it names the part of the body or not', () => {
    assert.deepEqual(
        errorsOfProblems([{ path: 'host', message: 'a' }, { path: 'options.port', message: 'b' }, { path: 'secrets.password', message: 'c' }, { path: 'host', message: 'again' }, { path: 'provider', message: 'd' }]),
        { host: 'a', port: 'b', password: 'c', provider: 'd' },
    );
});

test('a provider that is not installed has the command that installs it', () => {
    assert.equal(composerCommand(brevo), 'composer require symfony/brevo-mailer');
    assert.equal(composerCommand(smtp), null);
    assert.equal(composerCommand({ ...smtp, installed: false }), null);
});
