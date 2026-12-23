import { Suspense, type ReactNode } from "react";
import { AdminShell } from "@/views/admin";

export const metadata = { title: "Admin", robots: { index: false } };
export default function Layout({ children }: { children: ReactNode }) {
  return <Suspense><AdminShell>{children}</AdminShell></Suspense>;
}
