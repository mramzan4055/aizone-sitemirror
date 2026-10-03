// Type declarations for the dashboard (TypeScript) side of the embedded engine.
export class HttpError extends Error {
  status: number;
  constructor(status: number, message: string);
}
export type ServiceResult =
  | { status: number; json: unknown; file?: undefined }
  | { status: number; json?: undefined; file: { path: string; size: number; type: string; disposition: string } };
export function handle(input: {
  method: string;
  route: string;
  query?: URLSearchParams;
  body?: Record<string, unknown>;
  mode?: "embedded" | "remote";
  previewUrl: (id: string, token: string) => string;
}): Promise<ServiceResult>;
export function previewFile(id: string, token: string, rest: string): Promise<{ path: string; type: string } | null>;
export function previewCsp(frameAncestors?: string): string;
