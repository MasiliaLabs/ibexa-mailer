import React, { useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { Dialog } from '@masilia-admin-kit/Dialog';
import { TextField } from '@masilia-admin-kit/Field';
import { Button } from '@masilia-admin-kit/ids';
import { Muted } from '@masilia-admin-kit/Layout';
import type { Api } from './api';
import { errorsOfProblems } from './form';
import { t } from './messages';
import type { ScopeDto, TransportBody } from './types';

interface TestDialogProps {
    api: Api;
    scope: ScopeDto;
    name: string;
    /** The email of the person at the keyboard: who gets the mail unless they say otherwise */
    userEmail: string | null;
    /** The transport of the form, not saved yet; null for the one the scope really uses */
    draft: TransportBody | null;
    onClose: () => void;
}

type Outcome = { ok: boolean; message: string } | null;

/** Sends one mail by the transport of a scope (or by the one in the form), and shows what the provider answered. */
export function TestDialog({ api, scope, name, userEmail, draft, onClose }: TestDialogProps): React.ReactElement {
    const [to, setTo] = useState(userEmail ?? '');
    const [from, setFrom] = useState(scope.email ?? '');
    const [sending, setSending] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [outcome, setOutcome] = useState<Outcome>(null);

    const send = async (): Promise<void> => {
        setSending(true);
        setErrors({});
        setOutcome(null);
        const result = await api.test(scope.segment, { to, ...(from.trim() === '' ? {} : { from: from.trim() }), ...(draft === null ? {} : { transport: draft }) });
        setSending(false);
        if (result.ok) {
            setOutcome({ ok: true, message: t('test.sent', { from: result.data.from, to: result.data.to }) });

            return;
        }
        setErrors(errorsOfProblems(result.problems));
        setOutcome({ ok: false, message: result.problems.length > 0 ? t('test.invalid') : t('test.failed', { message: result.message }) });
    };

    return (
        <Dialog
            title={t('test.title')}
            variant="panel"
            closeLabel={t('action.close')}
            onClose={() => (sending ? undefined : onClose())}
            footer={(
                <>
                    <Button type="tertiary" onClick={onClose} disabled={sending}>{t('action.close')}</Button>
                    <Button type="primary" onClick={() => void send()} disabled={sending}>{sending ? t('action.sending') : t('action.send')}</Button>
                </>
            )}
        >
            <form onSubmit={(event) => { event.preventDefault(); void send(); }} noValidate>
                <p>{t('test.intro', { name })}</p>
                {draft !== null ? <p><Muted>{t('test.draft')}</Muted></p> : null}
                {outcome !== null ? <Alert type={outcome.ok ? 'success' : 'error'} title={outcome.message} /> : null}
                <TextField label={t('test.to')} required value={to} error={errors.to} autoComplete="email" onChange={setTo} autoFocus />
                <TextField label={t('test.from')} value={from} error={errors.from} hint={t('test.from.hint')} autoComplete="off" onChange={setFrom} />
            </form>
        </Dialog>
    );
}
