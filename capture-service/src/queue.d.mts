export function startWorker(options?: { mode?: string }): Promise<unknown>;
export function stopWorker(): void;
export function workerInfo(): { running: boolean; online: boolean } | null;
