"use client";

import clsx from "clsx";
import { useCallback, useEffect, useState } from "react";
import { Loading, PageHeader, useBusiness } from "@/components/business/shell";
import { useI18n } from "@/components/providers";
import { Button } from "@/components/ui/button";
import { Icon } from "@/components/ui/icons";
import { Badge } from "@/components/ui/misc";
import { Modal, useToast } from "@/components/ui/overlay";
import { api, ClientApiError } from "@/lib/client";
import type { BusinessMember, CompanyRole } from "@/lib/types";

const ROLES: CompanyRole[] = ["owner", "buyer", "viewer"];

export default function TeamPage() {
  const { dict } = useI18n();
  const { account, isOwner } = useBusiness();
  const b = dict.business;
  const toast = useToast();
  const [members, setMembers] = useState<BusinessMember[] | null>(null);
  const [adding, setAdding] = useState(false);
  const [form, setForm] = useState({ phone: "+961", role: "buyer" as CompanyRole, branch_id: "" });
  const [busy, setBusy] = useState(false);

  const load = useCallback(() => api<{ data: BusinessMember[] }>(`business/${account.id}/members`).then((r) => setMembers(r.data)), [account.id]);

  useEffect(() => {
    load();
  }, [load]);

  const fail = (e: unknown) => toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");

  const add = async () => {
    setBusy(true);
    try {
      await api(`business/${account.id}/members`, { body: { phone: form.phone.replace(/\s/g, ""), role: form.role, branch_id: form.branch_id ? Number(form.branch_id) : null } });
      setAdding(false);
      setForm({ phone: "+961", role: "buyer", branch_id: "" });
      toast(b.saved);
      load();
    } catch (e) {
      fail(e);
    } finally {
      setBusy(false);
    }
  };

  const update = (m: BusinessMember, body: Record<string, unknown>) =>
    api(`business/${account.id}/members/${m.id}`, { method: "PUT", body }).then(load).catch(fail);

  const remove = (m: BusinessMember) => {
    if (!confirm(b.removeConfirm)) return;
    api(`business/${account.id}/members/${m.id}`, { method: "DELETE" }).then(load).catch(fail);
  };

  return (
    <>
      <PageHeader title={b.team}>
        {isOwner && (
          <Button size="sm" onClick={() => setAdding(true)}>
            <Icon name="plus" className="size-4" />
            {b.addMember}
          </Button>
        )}
      </PageHeader>

      <div className="p-4 sm:p-8">
        {!members ? (
          <Loading />
        ) : (
          <div className="card overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="bg-sand/60 text-xs text-muted">
                <tr>
                  <th className="p-3 text-start font-semibold">{b.person}</th>
                  <th className="p-3 text-start font-semibold">{b.phone}</th>
                  <th className="p-3 text-start font-semibold">{b.role}</th>
                  <th className="p-3 text-start font-semibold">{b.branch}</th>
                  <th className="p-3" />
                </tr>
              </thead>
              <tbody className="divide-y divide-line">
                {members.map((m) => (
                  <tr key={m.id}>
                    <td className="p-3 font-semibold">{m.name ?? "—"}</td>
                    <td className="p-3" dir="ltr">{m.phone}</td>
                    <td className="p-3">
                      {isOwner ? (
                        <select value={m.role} onChange={(e) => update(m, { role: e.target.value })} className="field h-9 w-auto py-1 text-sm" aria-label={b.role}>
                          {ROLES.map((r) => <option key={r} value={r}>{b.roles[r]}</option>)}
                        </select>
                      ) : (
                        <Badge tone="gray">{b.roles[m.role]}</Badge>
                      )}
                    </td>
                    <td className="p-3">
                      {isOwner ? (
                        <select value={m.branch_id ?? ""} onChange={(e) => update(m, { branch_id: e.target.value ? Number(e.target.value) : null })} className="field h-9 w-auto py-1 text-sm" aria-label={b.onlyBranch}>
                          <option value="">{b.allBranches}</option>
                          {account.branches.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
                        </select>
                      ) : (
                        m.branch ?? b.allBranches
                      )}
                    </td>
                    <td className="p-3 text-end">
                      {isOwner && (
                        <button onClick={() => remove(m)} className="grid size-9 place-items-center rounded-full text-muted hover:bg-rose-50 hover:text-rose-700" aria-label={b.remove}>
                          <Icon name="trash" className="size-4" />
                        </button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        {!isOwner && <p className="mt-4 text-sm text-muted">{b.ownerOnly}</p>}
      </div>

      <Modal open={adding} onClose={() => setAdding(false)} title={b.addMember}>
        <div className="space-y-4">
          <label className="block">
            <span className="mb-2 block text-sm font-semibold">{b.memberPhone}</span>
            <input className="field" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} dir="ltr" inputMode="tel" />
          </label>
          <fieldset>
            <legend className="mb-2 text-sm font-semibold">{b.role}</legend>
            <div className="space-y-2">
              {ROLES.map((r) => (
                <button key={r} type="button" onClick={() => setForm({ ...form, role: r })} className={clsx("w-full rounded-2xl px-4 py-3 text-start ring-1", form.role === r ? "bg-brand-50 ring-brand-400" : "ring-line")}>
                  <span className="block text-sm font-semibold">{b.roles[r]}</span>
                  <span className="block text-xs text-muted">{b.roleHints[r]}</span>
                </button>
              ))}
            </div>
          </fieldset>
          <label className="block">
            <span className="mb-2 block text-sm font-semibold">{b.onlyBranch}</span>
            <select className="field" value={form.branch_id} onChange={(e) => setForm({ ...form, branch_id: e.target.value })}>
              <option value="">{b.allBranches}</option>
              {account.branches.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
            </select>
          </label>
          <Button className="w-full" loading={busy} disabled={form.phone.replace(/\D/g, "").length < 8} onClick={add}>{b.addMember}</Button>
        </div>
      </Modal>
    </>
  );
}
