import type { ApiErrorBody, ErrorCode, Variant } from './types';

/**
 * A refusal from the API, or a failure to reach it, in one shape.
 */
export class ApiError extends Error {
    constructor(
        public readonly code: ErrorCode,
        message: string,
        public readonly status: number,
        public readonly actions: string[] = [],
        public readonly details: Record<string, unknown> = {},
        public readonly retryAfter: number | null = null,
    ) {
        super(message);
        this.name = 'ApiError';
    }

    static offline(): ApiError {
        return new ApiError('offline', 'DipCatch cannot be reached.', 0);
    }

    /**
     * Read an error response. A body in the API's shape keeps its code; any
     * other body (a proxy page, a 500) becomes `server_error`.
     */
    static async fromResponse(response: Response): Promise<ApiError> {
        const retryHeader = response.headers.get('Retry-After');
        const retryAfter = retryHeader !== null && /^\d+$/.test(retryHeader) ? Number(retryHeader) : null;

        let body: unknown = null;

        try {
            body = await response.json();
        } catch {
            body = null;
        }

        const error = ApiError.errorBody(body);

        if (error === null) {
            return new ApiError('server_error', 'DipCatch had a problem. Try again later.', response.status, [], {}, retryAfter);
        }

        return new ApiError(error.code, error.message, response.status, error.actions, error.details, retryAfter);
    }

    /** For messages: errors cross the extension's message channel as plain data. */
    toJSON(): SerializedApiError {
        return {
            code: this.code,
            message: this.message,
            status: this.status,
            actions: this.actions,
            details: this.details,
            retryAfter: this.retryAfter,
        };
    }

    static fromJSON(data: SerializedApiError): ApiError {
        return new ApiError(data.code, data.message, data.status, data.actions, data.details, data.retryAfter);
    }

    variants(): Variant[] {
        const variants = this.details.variants;

        return Array.isArray(variants) ? (variants as Variant[]) : [];
    }

    private static errorBody(body: unknown): ApiErrorBody | null {
        if (typeof body !== 'object' || body === null || !('error' in body)) {
            return null;
        }

        const error = (body as { error: unknown }).error;

        if (typeof error !== 'object' || error === null) {
            return null;
        }

        const candidate = error as Partial<ApiErrorBody>;

        if (typeof candidate.code !== 'string' || typeof candidate.message !== 'string') {
            return null;
        }

        return {
            code: candidate.code,
            message: candidate.message,
            actions: Array.isArray(candidate.actions) ? candidate.actions : [],
            details: typeof candidate.details === 'object' && candidate.details !== null ? candidate.details : {},
        };
    }
}

export interface SerializedApiError {
    code: ErrorCode;
    message: string;
    status: number;
    actions: string[];
    details: Record<string, unknown>;
    retryAfter: number | null;
}
