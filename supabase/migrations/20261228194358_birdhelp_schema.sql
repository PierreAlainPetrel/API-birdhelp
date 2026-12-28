-- BirdHelp : schéma, règles d'accès et recherche par rayon.
-- Principe : rien n'est visible sans être connecté ; chacun ne modifie que
-- ce qui lui appartient ; les emails restent dans auth.users.

create extension if not exists postgis with schema extensions;

-- Tables ---------------------------------------------------------------------

create table public.profiles (
  id uuid primary key references auth.users (id) on delete cascade,
  display_name text check (char_length(display_name) between 1 and 80),
  created_at timestamptz not null default now()
);

create table public.categories (
  id smallint generated always as identity primary key,
  name text not null unique
);

create table public.health_statuses (
  id smallint generated always as identity primary key,
  name text not null unique
);

create table public.reports (
  id bigint generated always as identity primary key,
  author_id uuid not null default auth.uid()
    references public.profiles (id) on delete cascade,
  category_id smallint not null references public.categories (id),
  health_status_id smallint not null references public.health_statuses (id),
  location extensions.geography (point, 4326) not null,
  color text not null check (char_length(trim(color)) between 1 and 255),
  description text not null
    check (char_length(trim(description)) between 1 and 2000),
  -- Chemin dans le bucket « animals », toujours dans le dossier de l'auteur.
  photo_path text check (photo_path like author_id::text || '/%'),
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);

create index reports_location_idx on public.reports using gist (location);
create index reports_author_id_idx on public.reports (author_id);
create index reports_category_id_idx on public.reports (category_id);
create index reports_health_status_id_idx on public.reports (health_status_id);

insert into public.categories (name) values
  ('Oiseau'), ('Chat'), ('Chien'), ('Cheval'), ('Mouton'), ('Reptile'), ('Autre');

insert into public.health_statuses (name) values
  ('Blessé'), ('Errant'), ('Maltraité'), ('Mort');

-- Déclencheurs ---------------------------------------------------------------

-- Crée le profil à l'inscription (email ou Google).
create function public.handle_new_user()
returns trigger
language plpgsql
security definer
set search_path = ''
as $$
begin
  insert into public.profiles (id, display_name)
  values (
    new.id,
    nullif(left(trim(coalesce(
      new.raw_user_meta_data ->> 'full_name',
      new.raw_user_meta_data ->> 'name'
    )), 80), '')
  );
  return new;
end;
$$;

revoke execute on function public.handle_new_user() from public, anon, authenticated;

create trigger on_auth_user_created
  after insert on auth.users
  for each row execute function public.handle_new_user();

create function public.set_updated_at()
returns trigger
language plpgsql
set search_path = ''
as $$
begin
  new.updated_at = now();
  return new;
end;
$$;

create trigger reports_set_updated_at
  before update on public.reports
  for each row execute function public.set_updated_at();

-- Droits ---------------------------------------------------------------------
-- Supabase peut donner tous les droits par défaut : on repart de zéro. Les
-- colonnes non listées (auteur, dates) ne sont pas modifiables par l'app.

revoke all on public.profiles, public.categories, public.health_statuses,
  public.reports from anon, authenticated;

grant select on public.profiles, public.categories, public.health_statuses,
  public.reports to authenticated;
grant update (display_name) on public.profiles to authenticated;
grant insert (category_id, health_status_id, location, color, description, photo_path)
  on public.reports to authenticated;
grant update (category_id, health_status_id, location, color, description, photo_path)
  on public.reports to authenticated;
grant delete on public.reports to authenticated;

alter table public.profiles enable row level security;
alter table public.categories enable row level security;
alter table public.health_statuses enable row level security;
alter table public.reports enable row level security;

create policy "Profils visibles une fois connecté" on public.profiles
  for select to authenticated using (true);
create policy "Chacun modifie son profil" on public.profiles
  for update to authenticated
  using (id = (select auth.uid())) with check (id = (select auth.uid()));

create policy "Catégories visibles une fois connecté" on public.categories
  for select to authenticated using (true);
create policy "États visibles une fois connecté" on public.health_statuses
  for select to authenticated using (true);

create policy "Signalements visibles une fois connecté" on public.reports
  for select to authenticated using (true);
create policy "Chacun crée en son nom" on public.reports
  for insert to authenticated with check (author_id = (select auth.uid()));
create policy "Chacun modifie ses signalements" on public.reports
  for update to authenticated
  using (author_id = (select auth.uid()))
  with check (author_id = (select auth.uid()));
create policy "Chacun supprime ses signalements" on public.reports
  for delete to authenticated using (author_id = (select auth.uid()));

-- Lecture --------------------------------------------------------------------

-- Signalement prêt à afficher. security_invoker : les règles ci-dessus
-- s'appliquent aussi à travers la vue.
create view public.report_details
with (security_invoker = true)
as
select
  r.id,
  r.author_id,
  p.display_name as author_name,
  r.category_id,
  c.name as category,
  r.health_status_id,
  h.name as health_status,
  extensions.st_y(r.location::extensions.geometry) as latitude,
  extensions.st_x(r.location::extensions.geometry) as longitude,
  r.color,
  r.description,
  r.photo_path,
  r.created_at,
  r.updated_at
from public.reports r
join public.profiles p on p.id = r.author_id
join public.categories c on c.id = r.category_id
join public.health_statuses h on h.id = r.health_status_id;

revoke all on public.report_details from anon, authenticated;
grant select on public.report_details to authenticated;

-- Signalements à moins de radius_m mètres (200 km au plus), du plus proche au
-- plus lointain, 500 au maximum.
create function public.reports_within(
  latitude double precision,
  longitude double precision,
  radius_m double precision
)
returns table (
  id bigint,
  author_id uuid,
  author_name text,
  category text,
  health_status text,
  report_latitude double precision,
  report_longitude double precision,
  color text,
  description text,
  photo_path text,
  created_at timestamptz,
  distance_m double precision
)
language sql
stable
security invoker
set search_path = ''
as $$
  with origin as (
    select extensions.st_setsrid(
      extensions.st_makepoint(reports_within.longitude, reports_within.latitude),
      4326
    )::extensions.geography as point
  )
  select
    d.id, d.author_id, d.author_name, d.category, d.health_status,
    d.latitude, d.longitude, d.color, d.description, d.photo_path,
    d.created_at,
    extensions.st_distance(r.location, o.point) as distance_m
  from origin o
  join public.reports r
    on extensions.st_dwithin(r.location, o.point, least(radius_m, 200000))
  join public.report_details d on d.id = r.id
  order by distance_m
  limit 500;
$$;

revoke execute on function public.reports_within(double precision, double precision, double precision)
  from public, anon;
grant execute on function public.reports_within(double precision, double precision, double precision)
  to authenticated;

-- Photos ---------------------------------------------------------------------

insert into storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
values ('animals', 'animals', false, 5242880, array['image/jpeg', 'image/png', 'image/webp']);

create policy "Photos visibles une fois connecté" on storage.objects
  for select to authenticated using (bucket_id = 'animals');
create policy "Chacun envoie dans son dossier" on storage.objects
  for insert to authenticated with check (
    bucket_id = 'animals'
    and (storage.foldername(name))[1] = (select auth.uid())::text
  );
create policy "Chacun supprime ses photos" on storage.objects
  for delete to authenticated using (
    bucket_id = 'animals'
    and (storage.foldername(name))[1] = (select auth.uid())::text
  );
