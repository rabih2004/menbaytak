"use client";

import { useState } from "react";
import { BranchFields, emptyBranch, useStartSpot, type BranchInput } from "@/components/business/branch-form";
import { PageHeader, useBusiness } from "@/components/business/shell";
import { useI18n } from "@/components/providers";
import { Button } from "@/components/ui/button";
import { Icon } from "@/components/ui/icons";
import { Badge } from "@/components/ui/misc";
import { Modal, useToast } from "@/components/ui/overlay";
import { api, ClientApiError } from "@/lib/client";
import type { Branch } from "@/lib/types";

export default function BranchesPage() {
  const { dict } = useI18n();
  const { account, isOwner, reload } = useBusiness();
  const b = dict.business;
  const toast = useToast();
  const start = useStartSpot();
  const [editing, setEditing] = useState<{ id: number | null; value: BranchInput } | null>(null);
  const [busy, setBusy] = useState(false);

  const save = async () => {
    if (!editing) return;
    setBusy(true);
    try {
      if (editing.id) await api(`business/${account.id}/branches/${editing.id}`, { method: "PUT", body: editing.value });
      else await api(`business/${account.id}/branches`, { body: editing.value });
      await reload();
      setEditing(null);
      toast(b.saved);
    } catch (e) {
      toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
    } finally {
      setBusy(false);
    }
  };

  const toggle = async (branch: Branch) => {
    try {
      await api(`business/${account.id}/branches/${branch.id}`, { method: "PUT", body: { is_active: !branch.is_active } });
      await reload();
    } catch (e) {
      toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
    }
  };

  return (
    <>
      <PageHeader title={b.branches}>
        {isOwner && (
          <Button size="sm" onClick={() => setEditing({ id: null, value: emptyBranch(start) })}>
            <Icon name="plus" className="size-4" />
            {b.addBranch}
          </Button>
        )}
      </PageHeader>

      <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-8 xl:grid-cols-3">
        {account.branches.map((br) => (
          <div key={br.id} className="card space-y-2 p-5">
            <div className="flex items-start justify-between gap-2">
              <p className="font-bold">{br.name}</p>
              <Badge tone={br.is_active ? "olive" : "gray"}>{br.is_active ? b.open : b.closed}</Badge>
            </div>
            <p className="text-sm text-muted">{[br.area, br.street, br.building, br.floor].filter(Boolean).join(" · ") || "—"}</p>
            {(br.contact_name || br.contact_phone) && (
              <p className="flex items-center gap-1.5 text-sm"><Icon name="phone" className="size-4 text-muted" />{br.contact_name} <span dir="ltr">{br.contact_phone}</span></p>
            )}
            {isOwner && (
              <div className="flex gap-2 pt-2">
                <Button size="sm" variant="secondary" onClick={() => setEditing({ id: br.id, value: br })}><Icon name="edit" className="size-4" />{b.editBranch}</Button>
                <Button size="sm" variant="ghost" onClick={() => toggle(br)}>{br.is_active ? b.closed : b.open}</Button>
              </div>
            )}
          </div>
        ))}
        {!isOwner && <p className="text-sm text-muted sm:col-span-full">{b.ownerOnly}</p>}
      </div>

      <Modal open={!!editing} onClose={() => setEditing(null)} title={editing?.id ? b.editBranch : b.addBranch} wide>
        {editing && (
          <div className="space-y-4">
            <BranchFields value={editing.value} onChange={(value) => setEditing({ ...editing, value })} />
            <Button className="w-full" loading={busy} disabled={!editing.value.name.trim()} onClick={save}>{b.save}</Button>
          </div>
        )}
      </Modal>
    </>
  );
}
