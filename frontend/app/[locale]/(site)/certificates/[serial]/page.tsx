import type { P } from "@/lib/page";
import { CertificatePage } from "@/views/account";

export const metadata = { robots: { index: false } };
export default async function Page({ params }: P<"serial">) {
  return <CertificatePage serial={(await params).serial} />;
}
