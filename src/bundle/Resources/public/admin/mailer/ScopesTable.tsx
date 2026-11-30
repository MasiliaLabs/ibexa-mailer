import React, { useState } from 'react';

import { ConfirmDialog } from '@masilia-admin-kit/ConfirmDialog';
import { IconButton } from '@masilia-admin-kit/IconButton';
import { Muted } from '@masilia-admin-kit/Layout';
import { notify } from '@masilia-admin-kit/notify';
import { DataTable, TableHeader } from '@masilia-admin-kit/Table';
import type { Column } from '@masilia-admin-kit/Table';
import { Tag } from '@masilia-admin-kit/ids';
import type { Api } from './api';
import { t } from './messages';
import { providerLabel, scopeName, stateOf, tagType } from './rows';
import { TestDialog } from './TestDialog';
import { TransportForm } from './TransportForm';
import type { MailerData, ScopeDto } from './types';

interface ScopesTableProps {
    api: Api;
    data: MailerData;
    /** Loads the data again, after a write */
    onChange: () => Promise<void>;
}

/** The default scope and the sites, with what each sends through, and the actions that set it, test it or take it back. */
export function ScopesTable({ api, data, onChange }: ScopesTableProps): React.ReactElement {
    const [editing, setEditing] = useState<ScopeDto | null>(null);
    const [testing, setTesting] = useState<ScopeDto | null>(null);
    const [deleting, setDeleting] = useState<ScopeDto | null>(null);
    const [busy, setBusy] = useState(false);

    const name = (scope: ScopeDto): string => scopeName(scope, t('scope.default'));

    const remove = async (scope: ScopeDto): Promise<void> => {
        setBusy(true);
        const result = await api.remove(scope.segment);
        setBusy(false);
        setDeleting(null);
        if (result.ok) {
            notify('success', t('flash.deleted', { name: name(scope) }));
            await onChange();
        } else {
            notify('error', result.message);
        }
    };

    const columns: Column<ScopeDto>[] = [
        {
            key: 'scope',
            header: t('column.scope'),
            render: (scope) => (
                <>
                    <strong>{name(scope)}</strong>
                    <br />
                    <Muted>{scope.scope === '' ? t('scope.default_hint') : scope.scope}</Muted>
                </>
            ),
        },
        { key: 'provider', header: t('column.provider'), render: (scope) => (scope.transport === null ? <Muted>—</Muted> : providerLabel(data.providers, scope.transport.provider)) },
        {
            key: 'state',
            header: t('column.state'),
            render: (scope) => {
                const state = stateOf(scope);

                return (
                    <>
                        <Tag type={tagType(state)} size="small">{t(`state.${state}`)}</Tag>
                        {state === 'own' ? null : <>{' '}<Muted>{providerLabel(data.providers, scope.status.provider)}</Muted></>}
                        {scope.status.reason !== null && state !== 'own' ? <><br /><Muted>{scope.status.reason}</Muted></> : null}
                    </>
                );
            },
        },
        { key: 'updated', header: t('column.updated'), render: (scope) => (scope.transport?.updatedAt == null ? <Muted>—</Muted> : new Date(scope.transport.updatedAt).toLocaleString()) },
        ...(data.canManage ? [{
            key: 'actions',
            header: <span className="masilia-kit-sr-only">{t('column.actions')}</span>,
            actions: true,
            render: (scope: ScopeDto) => (
                <>
                    <IconButton icon="edit" label={t('action.edit', { name: name(scope) })} onClick={() => setEditing(scope)} />
                    <IconButton icon="message-email" label={t('action.test', { name: name(scope) })} onClick={() => setTesting(scope)} />
                    {scope.transport !== null ? <IconButton icon="trash" label={t('action.delete', { name: name(scope) })} onClick={() => setDeleting(scope)} /> : null}
                </>
            ),
        }] : []),
    ];

    return (
        <section className="masilia-mailer-list">
            <TableHeader headline={t('list.title')} count={data.scopes.length} />
            <DataTable columns={columns} rows={data.scopes} label={t('list.title')} rowKey={(scope) => scope.segment} empty={{ info: t('list.empty') }} />

            {editing !== null ? (
                <TransportForm
                    api={api}
                    scope={editing}
                    name={name(editing)}
                    providers={data.providers}
                    userEmail={data.userEmail}
                    onSaved={async () => { notify('success', t('flash.saved', { name: name(editing) })); await onChange(); }}
                    onClose={() => setEditing(null)}
                />
            ) : null}
            {testing !== null ? <TestDialog api={api} scope={testing} name={name(testing)} userEmail={data.userEmail} draft={null} onClose={() => setTesting(null)} /> : null}
            {deleting !== null ? (
                <ConfirmDialog
                    title={t('delete.title', { name: name(deleting) })}
                    confirmLabel={t('action.confirm_delete')}
                    cancelLabel={t('action.cancel')}
                    danger
                    busy={busy}
                    onConfirm={() => void remove(deleting)}
                    onCancel={() => setDeleting(null)}
                >
                    {deleting.scope === '' ? t('delete.text.default') : t('delete.text.site')}
                </ConfirmDialog>
            ) : null}
        </section>
    );
}
