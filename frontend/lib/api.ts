"use client";
import { useCallback, useEffect, useRef, useState } from "react";

export class ApiError extends Error {
  constructor(public status: number, message: string, public code?: string, public errors: Record<string, string[]> = {}, public data: Record<string, unknown> = {}) {
    super(message);
  }
}

const cookie = (name: string) => document.cookie.split("; ").find((c) => c.startsWith(`${name}=`))?.slice(name.length + 1);

/** All calls to the API from the browser. Adds the CSRF token to anything that changes data. */
export async function api<T = unknown>(path: string, method = "GET", body?: unknown): Promise<T> {
  const send = async () => {
    const headers: Record<string, string> = { Accept: "application/json", "X-Locale": document.documentElement.lang };
    if (method !== "GET") {
      if (!cookie("XSRF-TOKEN")) await fetch("/sanctum/csrf-cookie", { credentials: "same-origin" });
      headers["X-XSRF-TOKEN"] = decodeURIComponent(cookie("XSRF-TOKEN") ?? "");
    }
    const form = body instanceof FormData;
    if (body !== undefined && !form) headers["Content-Type"] = "application/json";
    return fetch(`/api/v1${path}`, { method, headers, credentials: "same-origin", body: body === undefined ? undefined : form ? body : JSON.stringify(body) });
  };
  let r: Response;
  try {
    r = await send();
    if (r.status === 419) {
      await fetch("/sanctum/csrf-cookie", { credentials: "same-origin" });
      r = await send();
    }
  } catch {
    throw new ApiError(0, "offline", "offline");
  }
  const data = r.headers.get("content-type")?.includes("json") ? await r.json() : {};
  if (!r.ok) throw new ApiError(r.status, data.message ?? r.statusText, data.code, data.errors, data);
  return data as T;
}

/** Loads data for a page. `initial` is what the server already rendered for guests. */
export function useApi<T>(path: string | null, initial?: T) {
  const [data, setData] = useState<T | undefined>(initial);
  const [error, setError] = useState<ApiError>();
  const [loading, setLoading] = useState(path !== null);
  const run = useRef(0);
  const load = useCallback(async () => {
    if (path === null) return setLoading(false);
    const id = ++run.current;
    setLoading(true);
    try {
      const d = await api<T>(path);
      if (id === run.current) {
        setData(d);
        setError(undefined);
      }
    } catch (e) {
      if (id === run.current) setError(e as ApiError);
    } finally {
      if (id === run.current) setLoading(false);
    }
  }, [path]);
  useEffect(() => {
    load();
  }, [load]);
  return { data, error, loading, reload: load, setData };
}
