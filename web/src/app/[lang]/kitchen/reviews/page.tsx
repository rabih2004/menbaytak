"use client";

import { useEffect, useState } from "react";
import { PageHeader } from "@/components/kitchen-dashboard/shell";
import { useI18n } from "@/components/providers";
import { Button } from "@/components/ui/button";
import { Badge, EmptyState, Spinner } from "@/components/ui/misc";
import { useToast } from "@/components/ui/overlay";
import { api, ClientApiError } from "@/lib/client";
import { dateTime } from "@/lib/format";
import type { Paginated } from "@/lib/types";

type Review = {
  id: number;
  order_number: string;
  reviewer_role: string;
  rating: number;
  sub_ratings: Record<string, number> | null;
  comment: string | null;
  tags: string[];
  reply: string | null;
  created_at: string;
};

export default function ReviewsPage() {
  const { locale, dict } = useI18n();
  const toast = useToast();
  const [reviews, setReviews] = useState<Review[] | null>(null);
  const [drafts, setDrafts] = useState<Record<number, string>>({});

  const load = () => api<Paginated<Review>>("kitchen/reviews").then((r) => setReviews(r.data));
  useEffect(() => {
    load();
  }, []);

  return (
    <>
      <PageHeader title={dict.dashboard.reviews} />
      <div className="mx-auto max-w-3xl space-y-4 p-4 sm:p-8">
        {!reviews ? (
          <div className="grid place-items-center py-24 text-brand-600"><Spinner className="size-8" /></div>
        ) : reviews.length === 0 ? (
          <EmptyState icon="star" title={dict.kitchen.noReviews} />
        ) : (
          reviews.map((r) => (
            <article key={r.id} className="card p-5">
              <header className="flex items-center justify-between">
                <span className="text-lg text-saffron-400">{"★".repeat(r.rating)}<span className="text-line">{"★".repeat(5 - r.rating)}</span></span>
                <span className="text-xs text-muted">#{r.order_number} · {dateTime(r.created_at, locale)}</span>
              </header>
              {r.reviewer_role === "driver" && <Badge tone="info" className="mt-2">{dict.order.driver}</Badge>}
              {r.sub_ratings && (
                <div className="mt-2 flex flex-wrap gap-1.5">
                  {Object.entries(r.sub_ratings).map(([k, v]) => <Badge key={k}>{k.replace("_", " ")} {v}/5</Badge>)}
                </div>
              )}
              {r.comment && <p className="mt-3 leading-relaxed">{r.comment}</p>}
              {r.tags.length > 0 && <div className="mt-2 flex flex-wrap gap-1.5">{r.tags.map((t) => <Badge key={t} tone="olive">{t}</Badge>)}</div>}

              {r.reviewer_role === "customer" && (
                r.reply ? (
                  <p className="mt-4 rounded-2xl bg-sand p-3 text-sm"><b>{dict.kitchen.replyFromCook}:</b> {r.reply}</p>
                ) : (
                  <div className="mt-4 flex gap-2">
                    <input value={drafts[r.id] ?? ""} onChange={(e) => setDrafts({ ...drafts, [r.id]: e.target.value })} placeholder={dict.dashboard.replyPlaceholder} className="field" />
                    <Button
                      variant="secondary"
                      disabled={!drafts[r.id]?.trim()}
                      onClick={async () => {
                        try {
                          await api(`kitchen/reviews/${r.id}/reply`, { body: { body: drafts[r.id] } });
                          load();
                        } catch (e) {
                          toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
                        }
                      }}
                    >
                      {dict.dashboard.reply}
                    </Button>
                  </div>
                )
              )}
            </article>
          ))
        )}
      </div>
    </>
  );
}
