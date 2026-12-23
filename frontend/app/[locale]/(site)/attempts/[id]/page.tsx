import type { P } from "@/lib/page";
import { AttemptPage } from "@/views/exams";

export const metadata = { robots: { index: false } };
export default async function Page({ params }: P<"id">) {
  return <AttemptPage id={(await params).id} />;
}
