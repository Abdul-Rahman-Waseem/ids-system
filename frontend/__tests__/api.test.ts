import { afterEach, describe, expect, it, vi } from 'vitest';
import { api, buildFlow, formatPercent } from '../lib/api';

afterEach(() => vi.unstubAllGlobals());

describe('buildFlow', () => {
  it('keeps text fields as text, converts the rest to numbers, skips blanks', () => {
    expect(buildFlow({ proto: 'tcp', state: 'FIN', dur: '0.12', spkts: '', service: ' http ' })).toEqual({
      proto: 'tcp',
      state: 'FIN',
      dur: 0.12,
      service: 'http',
    });
  });
});

describe('formatPercent', () => {
  it('formats a probability', () => {
    expect(formatPercent(0.9234)).toBe('92.3%');
  });
});

describe('api', () => {
  it('returns parsed JSON and sends the bearer token', async () => {
    const fetchMock = vi.fn().mockResolvedValue({ ok: true, json: async () => [{ id: 1 }] });
    vi.stubGlobal('fetch', fetchMock);
    expect(await api('/api/history', { token: 'abc' })).toEqual([{ id: 1 }]);
    expect(fetchMock.mock.calls[0][1].headers.Authorization).toBe('Bearer abc');
  });

  it('throws the server error message', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 401, json: async () => ({ error: 'Login required' }) }));
    await expect(api('/api/history')).rejects.toThrow('Login required');
  });
});
