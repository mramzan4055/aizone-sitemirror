"use client";

import * as React from "react";
import { Dialog as DialogPrimitive, AlertDialog as AlertPrimitive, DropdownMenu as MenuPrimitive } from "radix-ui";
import { X } from "lucide-react";
import { Button } from "./button";
import { cn } from "@/lib/utils";

export const Dialog = DialogPrimitive.Root;

export function DialogContent({ title, description, children, footer, size, className, onOpenAutoFocus }: { title: React.ReactNode; description?: React.ReactNode; children: React.ReactNode; footer?: React.ReactNode; size?: "sm"; className?: string; onOpenAutoFocus?: (e: Event) => void }) {
  return (
    <DialogPrimitive.Portal>
      <DialogPrimitive.Overlay className="dialog-overlay" />
      <DialogPrimitive.Content className={cn("dialog-content", size, className)} onOpenAutoFocus={onOpenAutoFocus}>
        <div className="dialog-header">
          <DialogPrimitive.Title className="dialog-title">{title}</DialogPrimitive.Title>
          {description ? <DialogPrimitive.Description className="dialog-desc">{description}</DialogPrimitive.Description> : <DialogPrimitive.Description className="sr-only">{title}</DialogPrimitive.Description>}
        </div>
        {children}
        {footer && <div className="dialog-footer">{footer}</div>}
        <DialogPrimitive.Close asChild>
          <Button variant="ghost" size="sm" icon className="dialog-close" aria-label="Close">
            <X />
          </Button>
        </DialogPrimitive.Close>
      </DialogPrimitive.Content>
    </DialogPrimitive.Portal>
  );
}

/** Confirmation dialog for destructive or important actions. */
export function Confirm({ open, onOpenChange, title, description, confirmLabel, tone = "danger", onConfirm, busy }: { open: boolean; onOpenChange: (v: boolean) => void; title: string; description: React.ReactNode; confirmLabel: string; tone?: "danger" | "primary"; onConfirm: () => void; busy?: boolean }) {
  return (
    <AlertPrimitive.Root open={open} onOpenChange={onOpenChange}>
      <AlertPrimitive.Portal>
        <AlertPrimitive.Overlay className="dialog-overlay" />
        <AlertPrimitive.Content className="dialog-content sm">
          <div className="dialog-header">
            <AlertPrimitive.Title className="dialog-title">{title}</AlertPrimitive.Title>
            <AlertPrimitive.Description className="dialog-desc">{description}</AlertPrimitive.Description>
          </div>
          <div className="dialog-footer" style={{ marginTop: 18 }}>
            <AlertPrimitive.Cancel asChild>
              <Button variant="secondary">Cancel</Button>
            </AlertPrimitive.Cancel>
            <Button variant={tone} loading={busy} onClick={onConfirm}>
              {confirmLabel}
            </Button>
          </div>
        </AlertPrimitive.Content>
      </AlertPrimitive.Portal>
    </AlertPrimitive.Root>
  );
}

export const Menu = MenuPrimitive.Root;
export const MenuTrigger = MenuPrimitive.Trigger;
export function MenuContent({ children, align = "end" }: { children: React.ReactNode; align?: "start" | "end" | "center" }) {
  return (
    <MenuPrimitive.Portal>
      <MenuPrimitive.Content className="menu-content" align={align} sideOffset={6}>
        {children}
      </MenuPrimitive.Content>
    </MenuPrimitive.Portal>
  );
}
export function MenuItem({ children, onSelect, danger, disabled }: { children: React.ReactNode; onSelect?: () => void; danger?: boolean; disabled?: boolean }) {
  return (
    <MenuPrimitive.Item className={cn("menu-item", danger && "danger")} onSelect={onSelect} disabled={disabled}>
      {children}
    </MenuPrimitive.Item>
  );
}
export const MenuSeparator = () => <MenuPrimitive.Separator className="menu-separator" />;
export const MenuLabel = ({ children }: { children: React.ReactNode }) => <MenuPrimitive.Label className="menu-label">{children}</MenuPrimitive.Label>;
