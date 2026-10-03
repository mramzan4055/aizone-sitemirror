declare module "*capture-service/src/browser.mjs" {
  export function startBrowserSupervisor(options?: { prewarm?: boolean }): void;
  export function stopBrowserSupervisor(): Promise<void>;
  export const supervisor: any;
}

declare module "*capture-service/src/queue.mjs" {
  export function startWorker(options?: { mode?: string }): Promise<void>;
}

declare module "*capture-service/src/service.mjs" {
  export function handle(request: Request, path: string[], query?: URLSearchParams): Promise<Response>;
  export function previewFile(path: string[]): Promise<Response | null>;
  export function previewCsp(): string;
}

declare module "*.mjs" {
  const content: any;
  export default content;
}
