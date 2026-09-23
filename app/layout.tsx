import type { Metadata } from "next";
import "./globals.css";

export const metadata: Metadata = {
  title: "AiZone SiteMirror",
  description: "Capture public websites into editable frontend projects. Review pages, compare layouts, and export local assets.",
  robots: { index: false, follow: false },
  other: {
    "codex-preview": "development",
  },
  icons: {
    icon: "/favicon.svg",
    shortcut: "/favicon.svg",
  },
};

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html lang="en">
      <body className="antialiased">{children}</body>
    </html>
  );
}
