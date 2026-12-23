import type { ReactNode } from "react";
import { Consent, Footer, Header } from "@/components/shell";
import { guest } from "@/lib/server";
import type { Bootstrap } from "@/lib/types";

export default async function SiteLayout({ children }: { children: ReactNode }) {
  const s = (await guest<Bootstrap>("/bootstrap"))?.settings;
  return (
    <>
      <Header beta={s?.beta_notice} />
      <main id="main" className="mx-auto min-h-[60vh] max-w-6xl px-4 py-8">{children}</main>
      <Footer email={s?.support_email} />
      <Consent id={s?.analytics_id} />
    </>
  );
}
