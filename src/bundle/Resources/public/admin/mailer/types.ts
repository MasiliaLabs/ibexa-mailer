/** What the JSON API of the page answers (see MailerApiController): no secret in any of it, only which secrets are set. */

export interface FieldDto {
    key: string;
    /** `user`, `password`, `host`, `port` or `option`: the place of the field in the DSN (the page does not need it) */
    role: string;
    /** `text`, `number` or `bool` */
    type: 'text' | 'number' | 'bool';
    secret: boolean;
    required: boolean;
    /** The variants that use the field; empty for all of them */
    variants: string[];
    default: string | null;
}

export interface ProviderDto {
    key: string;
    label: string;
    /** The Composer package of the bridge; empty for what Symfony Mailer has built in */
    package: string;
    installed: boolean;
    /** The DSN scheme of each variant, by key of variant */
    variants: Record<string, string>;
    fields: FieldDto[];
}

export interface TransportDto {
    provider: string;
    variant: string;
    options: Record<string, string>;
    secretsSet: string[];
    enabled: boolean;
    updatedAt: string | null;
}

export type Source = 'site' | 'default' | 'fallback';

export interface StatusDto {
    source: Source;
    provider: string | null;
    reason: string | null;
}

export interface ScopeDto {
    /** '' for the default scope, else the identifier of a site */
    scope: string;
    /** What the paths of the API call the scope: `_default` for the default one */
    segment: string;
    name: string | null;
    email: string | null;
    transport: TransportDto | null;
    status: StatusDto;
}

export interface MailerData {
    canManage: boolean;
    assistant: boolean;
    userEmail: string | null;
    scopes: ScopeDto[];
    providers: ProviderDto[];
}

/** What is sent to save a transport (or to try one). */
export interface TransportBody {
    provider: string;
    variant: string;
    options: Record<string, string>;
    secrets: Record<string, string>;
    enabled: boolean;
}
