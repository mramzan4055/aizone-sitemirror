import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { authConfigured, isAuthenticated } from "@/lib/server/auth";
import { LoginForm } from "@/components/app/login-form";

export const dynamic = "force-dynamic";
export const metadata: Metadata = { title: "Sign in" };

export default async function LoginPage({ searchParams }: { searchParams: Promise<{ expired?: string }> }) {
  if (await isAuthenticated()) redirect("/");
  const { expired } = await searchParams;
  const trialPassword = process.env.ADMIN_PASSWORD || "adminpassword123";
  return <LoginForm configured={authConfigured()} expired={expired === "1"} trialPassword={trialPassword} />;
}
