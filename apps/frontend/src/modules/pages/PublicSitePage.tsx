import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { Button } from '@/components/ui/Button';

interface PublicWebsiteSection {
  id?: string;
  type?: string;
  heading?: string;
  body?: string;
  cta_label?: string;
  cta_href?: string;
}

interface PublicWebsitePost {
  id: string;
  slug: string;
  title: string;
  excerpt?: string | null;
  body: string;
  published_at?: string | null;
}

interface PublicWebsitePagePayload {
  id: string;
  slug: string;
  title: string;
  seo_title?: string | null;
  seo_description?: string | null;
  sections?: PublicWebsiteSection[];
  posts?: PublicWebsitePost[];
  status: string;
  version?: number;
  locale?: string;
}

interface PublicWebsiteFeedPayload {
  pages: PublicWebsitePagePayload[];
  posts: PublicWebsitePost[];
}

export function PublicSitePage() {
  const { slug } = useParams();
  const [page, setPage] = useState<PublicWebsitePagePayload | null>(null);
  const [feed, setFeed] = useState<PublicWebsiteFeedPayload | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    let cancelled = false;
    setLoading(true);
    setError(null);
    setPage(null);
    setFeed(null);

    const endpoint = slug ? `/api/v1/website/public/${encodeURIComponent(slug)}` : '/api/v1/website/public';

    fetch(endpoint, { headers: { Accept: 'application/json' } })
      .then(async (res) => {
        if (!res.ok) {
          throw new Error(res.status === 404 ? 'Published page not found.' : `Unable to load page (${res.status}).`);
        }
        return (await res.json()) as { data?: PublicWebsitePagePayload | PublicWebsiteFeedPayload };
      })
      .then((json) => {
        if (!cancelled) {
          if (slug) {
            setPage((json.data as PublicWebsitePagePayload) ?? null);
          } else {
            setFeed((json.data as PublicWebsiteFeedPayload) ?? { pages: [], posts: [] });
          }
          setLoading(false);
        }
      })
      .catch((err: unknown) => {
        if (!cancelled) {
          setError(err instanceof Error ? err.message : 'Unable to load published page.');
          setLoading(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [slug]);

  useEffect(() => {
    if (page?.seo_title || page?.title) {
      document.title = page.seo_title || page.title;
    } else if (!slug) {
      document.title = 'FunaOS Public Site';
    }
  }, [page, slug]);

  if (loading) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-slate-50 px-6 text-sm text-slate-500">
        Loading published site...
      </div>
    );
  }

  if (!slug && feed) {
    return (
      <div className="min-h-screen bg-slate-50 text-slate-900">
        <header className="border-b border-slate-200 bg-white">
          <div className="mx-auto flex max-w-5xl items-center justify-between px-6 py-4">
            <div className="flex items-center gap-3">
              <span className="rounded-lg bg-indigo-600 px-2.5 py-1 text-xs font-bold text-white">FunaOS</span>
              <span className="text-sm font-semibold text-slate-900">Public CMS Directory & Blog</span>
            </div>
            <Link to="/website" className="text-xs font-medium text-indigo-600 hover:underline">
              Open Website Studio
            </Link>
          </div>
        </header>

        <main className="mx-auto max-w-5xl space-y-8 px-6 py-10">
          <section className="space-y-3">
            <h1 className="text-2xl font-bold tracking-tight text-slate-900">Published Pages</h1>
            {feed.pages.length === 0 ? (
              <p className="text-sm text-slate-500">No published website pages yet.</p>
            ) : (
              <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                {feed.pages.map((p) => (
                  <Link
                    key={p.id}
                    to={`/site/${p.slug}`}
                    className="rounded-xl border border-slate-200 bg-white p-5 transition hover:border-indigo-300"
                  >
                    <p className="text-base font-semibold text-slate-900">{p.title}</p>
                    <p className="mt-1 font-mono text-xs text-slate-400">/{p.slug}</p>
                    {p.seo_description && <p className="mt-2 text-xs text-slate-600">{p.seo_description}</p>}
                  </Link>
                ))}
              </div>
            )}
          </section>

          <section className="space-y-3">
            <h2 className="text-lg font-semibold text-slate-900">Latest Blog Posts</h2>
            {feed.posts.length === 0 ? (
              <p className="text-sm text-slate-500">No published blog articles yet.</p>
            ) : (
              <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                {feed.posts.map((post) => (
                  <article key={post.id} className="rounded-xl border border-slate-200 bg-white p-5">
                    <h3 className="text-base font-semibold text-slate-900">{post.title}</h3>
                    <p className="mt-2 text-xs leading-relaxed text-slate-600">{post.excerpt || post.body}</p>
                  </article>
                ))}
              </div>
            )}
          </section>
        </main>
      </div>
    );
  }

  if (error || !page) {
    return (
      <div className="flex min-h-screen flex-col items-center justify-center gap-4 bg-slate-50 px-6 text-center">
        <p className="text-xs font-semibold uppercase tracking-widest text-slate-400">FunaOS Website</p>
        <h1 className="text-2xl font-bold text-slate-900">Page Unavailable</h1>
        <p className="max-w-md text-sm text-slate-600">{error || 'Published page not found.'}</p>
        <div className="flex gap-2">
          <Link to="/site">
            <Button variant="outline">Browse Public Directory</Button>
          </Link>
          <Link to="/website">
            <Button variant="outline">Back to Website Studio</Button>
          </Link>
        </div>
      </div>
    );
  }

  const [hero, ...restSections] = page.sections ?? [];

  return (
    <div className="min-h-screen bg-slate-50 text-slate-900">
      <header className="border-b border-slate-200 bg-white">
        <div className="mx-auto flex max-w-5xl items-center justify-between px-6 py-4">
          <div className="flex items-center gap-3">
            <Link to="/site" className="rounded-lg bg-indigo-600 px-2.5 py-1 text-xs font-bold text-white">FunaOS</Link>
            <span className="text-sm font-semibold text-slate-900">{page.title}</span>
          </div>
          <div className="flex items-center gap-3 text-xs">
            <Link to="/site" className="text-indigo-600 hover:underline">All Pages &amp; Blog</Link>
            <span className="font-mono text-slate-400">/{page.slug} · v{page.version ?? 1}</span>
          </div>
        </div>
      </header>

      <main className="mx-auto max-w-5xl space-y-6 px-6 py-10">
        <section className="rounded-2xl bg-gradient-to-br from-indigo-600 to-slate-900 p-8 text-white shadow-sm">
          <p className="text-xs font-semibold uppercase tracking-wider text-indigo-200">
            {page.seo_title || page.title}
          </p>
          <h1 className="mt-2 text-3xl font-bold tracking-tight">
            {hero?.heading || page.title}
          </h1>
          {(hero?.body || page.seo_description) && (
            <p className="mt-3 max-w-2xl text-sm leading-relaxed text-indigo-100">
              {hero?.body || page.seo_description}
            </p>
          )}
          {hero?.cta_label && (
            <div className="mt-6">
              <a
                href={hero.cta_href || '#'}
                className="inline-flex items-center rounded-lg bg-white px-4 py-2 text-xs font-semibold text-slate-900 hover:bg-indigo-50"
              >
                {hero.cta_label}
              </a>
            </div>
          )}
        </section>

        {restSections.length > 0 && (
          <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
            {restSections.map((section, idx) => (
              <article key={section.id || idx} className="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                <h2 className="text-base font-semibold text-slate-900">{section.heading || 'Section'}</h2>
                {section.body && <p className="mt-2 text-sm leading-relaxed text-slate-600">{section.body}</p>}
              </article>
            ))}
          </div>
        )}

        {(page.posts || []).length > 0 && (
          <section className="space-y-3 pt-4">
            <h2 className="text-lg font-semibold text-slate-900">Recent Announcements &amp; Blog</h2>
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
              {page.posts!.map((post) => (
                <article key={post.id} className="rounded-xl border border-slate-200 bg-white p-5">
                  <h3 className="text-sm font-semibold text-slate-900">{post.title}</h3>
                  <p className="mt-1.5 text-xs text-slate-600">{post.excerpt || post.body}</p>
                </article>
              ))}
            </div>
          </section>
        )}
      </main>
    </div>
  );
}
