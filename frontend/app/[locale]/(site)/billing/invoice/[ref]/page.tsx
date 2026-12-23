import type { P } from "@/lib/page";
import { Invoice } from "@/views/pricing";

export const metadata = { robots: { index: false } };
export default async function Page({ params }: P<"ref">) {
  return <Invoice reference={(await params).ref} />;
}
