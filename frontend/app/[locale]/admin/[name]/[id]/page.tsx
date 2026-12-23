import type { P } from "@/lib/page";
import { RecordForm } from "@/views/admin";

export default async function Page({ params }: P<"name" | "id">) {
  const { name, id } = await params;
  return <RecordForm key={`${name}${id}`} name={name} id={id} />;
}
