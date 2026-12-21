export const API_URL = process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:8080';

export type Prediction = {
  id: number;
  class: 'Normal' | 'Attack';
  confidence: number;
};

export async function api<T>(path: string, options: { method?: string; body?: unknown; token?: string } = {}): Promise<T> {
  const res = await fetch(`${API_URL}${path}`, {
    method: options.method ?? 'GET',
    headers: {
      'Content-Type': 'application/json',
      ...(options.token ? { Authorization: `Bearer ${options.token}` } : {}),
    },
    body: options.body ? JSON.stringify(options.body) : undefined,
  });
  const data = await res.json();
  if (!res.ok) throw new Error(data.error ?? `Request failed (${res.status})`);
  return data as T;
}

/** Turns form text fields into a flow record: text for proto/service/state, numbers for the rest. */
export function buildFlow(fields: Record<string, string>): Record<string, string | number> {
  const textFields = ['proto', 'service', 'state'];
  const flow: Record<string, string | number> = {};
  for (const [key, value] of Object.entries(fields)) {
    if (value.trim() === '') continue;
    flow[key] = textFields.includes(key) ? value.trim() : Number(value);
  }
  return flow;
}

export function formatPercent(value: number): string {
  return `${(value * 100).toFixed(1)}%`;
}
