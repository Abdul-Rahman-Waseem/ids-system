'use client';

import { useState } from 'react';
import { api, buildFlow, formatPercent, Prediction } from '../lib/api';

type HistoryItem = Prediction & { created_at: string };
type Detail = HistoryItem & { input: Record<string, string | number> };

// A sample network flow (the other 31 features default to 0 in the model service)
const SAMPLE: Record<string, string> = {
  proto: 'tcp', service: 'http', state: 'FIN', dur: '0.12', spkts: '6', dpkts: '4',
  sbytes: '258', dbytes: '172', rate: '74.2', sttl: '252', dttl: '254',
};

export default function Home() {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [token, setToken] = useState('');
  const [fields, setFields] = useState<Record<string, string>>(SAMPLE);
  const [result, setResult] = useState<Prediction | null>(null);
  const [history, setHistory] = useState<HistoryItem[]>([]);
  const [detail, setDetail] = useState<Detail | null>(null);
  const [message, setMessage] = useState('');

  async function run(action: () => Promise<void>) {
    try {
      setMessage('');
      await action();
    } catch (e) {
      setMessage((e as Error).message);
    }
  }

  const register = () =>
    run(async () => {
      await api('/api/register', { method: 'POST', body: { email, password } });
      setMessage('Registered. You can log in now.');
    });

  const login = () =>
    run(async () => {
      const res = await api<{ token: string }>('/api/login', { method: 'POST', body: { email, password } });
      setToken(res.token);
      setHistory(await api<HistoryItem[]>('/api/history', { token: res.token }));
    });

  const predict = () =>
    run(async () => {
      setResult(await api<Prediction>('/api/predict', { method: 'POST', token, body: buildFlow(fields) }));
      setHistory(await api<HistoryItem[]>('/api/history', { token }));
    });

  const openDetail = (id: number) => run(async () => setDetail(await api<Detail>(`/api/history/${id}`, { token })));

  return (
    <main>
      <h1>Network Intrusion Detection System ali pirzada yyyyy</h1>

      <section>
        <h2>Account</h2>
        <input placeholder="email" value={email} onChange={(e) => setEmail(e.target.value)} />{' '}
        <input placeholder="password" type="password" value={password} onChange={(e) => setPassword(e.target.value)} />{' '}
        <button onClick={register}>Register</button> <button onClick={login}>Login</button>
        <p data-testid="status">{token ? 'Status: logged in' : 'Status: logged out'}</p>
      </section>

      {token && (
        <>
          <section>
            <h2>Check a network flow</h2>
            {Object.keys(SAMPLE).map((name) => (
              <label key={name} style={{ display: 'inline-block', margin: '0 8px 8px 0' }}>
                {name}{' '}
                <input
                  size={8}
                  value={fields[name] ?? ''}
                  onChange={(e) => setFields({ ...fields, [name]: e.target.value })}
                />
              </label>
            ))}
            <div>
              <button onClick={predict}>Predict</button>
            </div>
            {result && (
              <p data-testid="result">
                Result: <strong>{result.class}</strong> ({formatPercent(result.confidence)} confidence)
              </p>
            )}
          </section>

          <section>
            <h2>History</h2>
            <ul>
              {history.map((h) => (
                <li key={h.id}>
                  <button onClick={() => openDetail(h.id)}>#{h.id}</button> {h.class} ({formatPercent(h.confidence)}) {h.created_at}
                </li>
              ))}
            </ul>
            {detail && <pre>{JSON.stringify(detail, null, 2)}</pre>}
          </section>
        </>
      )}

      <p data-testid="message">{message}</p>
    </main>
  );
}
