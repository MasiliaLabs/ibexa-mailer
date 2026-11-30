import React, { useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { Dialog } from '@masilia-admin-kit/Dialog';
import { DropdownField } from '@masilia-admin-kit/Dropdown';
import { TextField } from '@masilia-admin-kit/Field';
import { Button } from '@masilia-admin-kit/ids';
import { ToggleField } from '@masilia-admin-kit/Toggle';
import type { Api } from './api';
import { bodyOf, composerCommand, draftOf, emptyDraft, errorsOfProblems, fieldsOf, isOn, valueOf, validate, withProvider } from './form';
import type { Draft } from './form';
import { t } from './messages';
import { TestDialog } from './TestDialog';
import type { FieldDto, ProviderDto, ScopeDto } from './types';

interface TransportFormProps {
    api: Api;
    scope: ScopeDto;
    name: string;
    providers: ProviderDto[];
    userEmail: string | null;
    /** The transport was saved */
    onSaved: () => Promise<void>;
    onClose: () => void;
}

/** The text of a field: its translation, else the key (a field the translations do not know yet). */
function fieldLabel(key: string): string {
    const text = t(`field.${key}`);

    return text === `field.${key}` ? key : text;
}

/** The form of the transport of a scope: the provider, the way to connect, and the fields that provider and way ask for. */
export function TransportForm({ api, scope, name, providers, userEmail, onSaved, onClose }: TransportFormProps): React.ReactElement {
    const saved = scope.transport;
    const [draft, setDraft] = useState<Draft>(saved === null ? emptyDraft(providers) : draftOf(saved));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [serverError, setServerError] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const [trying, setTrying] = useState(false);
    const provider = providers.find((candidate) => candidate.key === draft.provider);
    const command = provider === undefined ? null : composerCommand(provider);

    const patch = (changes: Partial<Draft>): void => setDraft((current) => ({ ...current, ...changes }));
    const setValue = (key: string, value: string): void => setDraft((current) => ({ ...current, values: { ...current.values, [key]: value } }));
    const setSecret = (key: string, value: string): void => setDraft((current) => ({ ...current, secrets: { ...current.secrets, [key]: value } }));

    /** The mistakes of the form, said in words; true when there are none. */
    const check = (): boolean => {
        if (provider === undefined) {
            return false;
        }
        const found = validate(draft, provider, saved);
        setErrors(Object.fromEntries(Object.entries(found).map(([key, code]) => [key, t(`form.${code}`)])));
        setServerError(Object.keys(found).length > 0 ? t('form.fix') : null);

        return Object.keys(found).length === 0;
    };

    const submit = async (): Promise<void> => {
        if (provider === undefined || command !== null || !check()) {
            return;
        }
        setSaving(true);
        const result = await api.save(scope.segment, bodyOf(draft, provider));
        setSaving(false);
        if (result.ok) {
            await onSaved();
            onClose();

            return;
        }
        setErrors(errorsOfProblems(result.problems));
        setServerError(result.message);
    };

    const renderField = (field: FieldDto): React.ReactElement => {
        const label = fieldLabel(field.key);
        const error = errors[field.key];
        const key = `${draft.provider}.${draft.variant}.${field.key}`;
        if (field.type === 'bool') {
            return <ToggleField key={key} label={label} checked={isOn(valueOf(draft, field))} onLabel={t('form.enabled.on')} offLabel={t('form.enabled.off')} error={error} onChange={(on) => setValue(field.key, on ? '1' : '0')} />;
        }
        if (field.secret) {
            const isSet = saved !== null && saved.provider === draft.provider && saved.secretsSet.includes(field.key);

            return (
                <TextField
                    key={key}
                    label={label}
                    type="password"
                    required={field.required && !isSet}
                    value={valueOf(draft, field)}
                    error={error}
                    autoComplete="new-password"
                    placeholder={isSet ? t('form.secret.set') : ''}
                    hint={isSet ? t('form.secret.keep') : undefined}
                    onChange={(value) => setSecret(field.key, value)}
                />
            );
        }

        return (
            <TextField
                key={key}
                label={label}
                type={field.type === 'number' ? 'number' : 'text'}
                inputMode={field.type === 'number' ? 'numeric' : 'text'}
                required={field.required}
                value={valueOf(draft, field)}
                error={error}
                autoComplete="off"
                onChange={(value) => setValue(field.key, value)}
            />
        );
    };

    const variants = provider === undefined ? [] : Object.keys(provider.variants);

    return (
        <>
            <Dialog
                title={t('form.title', { name })}
                variant="panel"
                closeLabel={t('action.close')}
                onClose={() => (saving ? undefined : onClose())}
                footer={(
                    <>
                        <Button type="tertiary" onClick={onClose} disabled={saving}>{t('action.cancel')}</Button>
                        <Button type="secondary" onClick={() => { if (check()) { setTrying(true); } }} disabled={saving || provider === undefined || command !== null}>{t('action.try')}</Button>
                        <Button type="primary" onClick={() => void submit()} disabled={saving || provider === undefined || command !== null}>{saving ? t('action.saving') : t('action.save')}</Button>
                    </>
                )}
            >
                <form onSubmit={(event) => { event.preventDefault(); void submit(); }} noValidate>
                    {serverError !== null ? <Alert type="error" title={serverError} /> : null}

                    <DropdownField
                        label={t('form.provider')}
                        required
                        value={draft.provider}
                        error={errors.provider}
                        options={providers.map((candidate) => ({ value: candidate.key, label: candidate.installed ? candidate.label : t('form.not_installed', { label: candidate.label }) }))}
                        onChange={(key) => {
                            const next = providers.find((candidate) => candidate.key === key);
                            if (next !== undefined) {
                                setDraft((current) => withProvider(current, next));
                                setErrors({});
                            }
                        }}
                    />
                    {command !== null ? <Alert type="warning" title={t('form.install')}><code>{command}</code></Alert> : null}
                    {variants.length > 1 && provider !== undefined ? (
                        <DropdownField
                            label={t('form.variant')}
                            required
                            value={draft.variant}
                            error={errors.variant}
                            options={variants.map((variant) => ({ value: variant, label: t(`variant.${variant}`) === `variant.${variant}` ? variant : t(`variant.${variant}`) }))}
                            onChange={(variant) => { patch({ variant }); setErrors({}); }}
                        />
                    ) : null}
                    {provider !== undefined && command === null ? fieldsOf(provider, draft.variant).map(renderField) : null}
                    <ToggleField label={t('form.enabled')} checked={draft.enabled} onLabel={t('form.enabled.on')} offLabel={t('form.enabled.off')} hint={t('form.enabled.hint')} onChange={(enabled) => patch({ enabled })} />
                </form>
            </Dialog>
            {trying && provider !== undefined ? <TestDialog api={api} scope={scope} name={name} userEmail={userEmail} draft={bodyOf(draft, provider)} onClose={() => setTrying(false)} /> : null}
        </>
    );
}
