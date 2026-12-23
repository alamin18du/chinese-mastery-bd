import type { P } from "@/lib/page";
import { RecordList } from "@/views/admin";

export default async function Page({ params }: P<"name">) {
  return <RecordList name={(await params).name} />;
}
