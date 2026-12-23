"use client";
import { useRouter, usePathname } from "next/navigation";
import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from "react";
import { api, ApiError } from "./api";
import { useI18n } from "./i18n";
import type { User } from "./types";

type Ctx = { user: User | null | undefined; setUser: (u: User | null) => void; refresh: () => Promise<void>; signOut: () => Promise<void> };
const Auth = createContext<Ctx>({ user: undefined, setUser: () => {}, refresh: async () => {}, signOut: async () => {} });

/** `user` is undefined while loading and null for guests. */
export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>();
  const refresh = useCallback(async () => {
    try {
      setUser((await api<{ user: User | null }>("/auth/me")).user);
    } catch {
      setUser((u) => u ?? null);
    }
  }, []);
  useEffect(() => { refresh(); }, [refresh]);
  const signOut = async () => {
    await api("/auth/logout", "POST").catch(() => {});
    setUser(null);
  };
  return <Auth.Provider value={{ user, setUser, refresh, signOut }}>{children}</Auth.Provider>;
}

export const useAuth = () => useContext(Auth);

/** Turns any failure into a sentence for the person using the site. */
export function useErrorText() {
  const { t } = useI18n();
  return (e: unknown) => {
    if (!(e instanceof ApiError)) return t("error.unknown");
    if (e.status === 0) return t("error.offline");
    if (e.status === 429) return t("error.tooMany");
    if (e.status === 402) return t("locked.title");
    if (e.status === 401) return t("error.signIn");
    if (e.status >= 500 && e.status !== 502) return t("error.unknown");
    const first = Object.values(e.errors)[0]?.[0];
    return first ?? e.message;
  };
}

/** For pages that need an account. Sends guests to sign in and brings them back afterwards. */
export function useMember() {
  const { user } = useAuth();
  const router = useRouter();
  const path = usePathname();
  const { href } = useI18n();
  useEffect(() => {
    if (user === null) router.replace(`${href("/login")}?next=${encodeURIComponent(path)}`);
    else if (user && !user.verified) router.replace(href("/verify-email"));
  }, [user, path, router, href]);
  return user?.verified ? user : null;
}
