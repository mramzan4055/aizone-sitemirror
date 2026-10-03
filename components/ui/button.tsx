import * as React from "react";
import { Slot } from "radix-ui";
import { LoaderCircle } from "lucide-react";
import { cn } from "@/lib/utils";

type Variant = "primary" | "secondary" | "ghost" | "danger" | "soft-danger" | "link";
type Size = "sm" | "md" | "lg";

export type ButtonProps = React.ComponentProps<"button"> & {
  variant?: Variant;
  size?: Size;
  icon?: boolean;
  loading?: boolean;
  block?: boolean;
  asChild?: boolean;
};

export function Button({ variant = "secondary", size = "md", icon, loading, block, asChild, className, children, disabled, type = "button", ...props }: ButtonProps) {
  const cls = cn("btn", `btn-${variant}`, size !== "md" && `btn-${size}`, icon && "btn-icon", block && "btn-block", className);
  if (asChild) {
    return (
      <Slot.Root className={cls} {...props}>
        {children}
      </Slot.Root>
    );
  }
  return (
    <button type={type} className={cls} disabled={disabled || loading} aria-busy={loading || undefined} {...props}>
      {loading && <LoaderCircle className="spin" aria-hidden />}
      {children}
    </button>
  );
}
