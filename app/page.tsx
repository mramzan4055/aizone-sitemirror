import { redirect } from "next/navigation";
import { isAuthenticated } from "@/lib/server/auth";
import { Workspace } from "@/components/app/workspace";

export const dynamic = "force-dynamic";

export default async function Home() {
  if (!(await isAuthenticated())) redirect("/login");
  return <Workspace />;
}
