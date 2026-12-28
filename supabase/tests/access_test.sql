-- Vérifie les règles d'accès et la recherche par rayon. S'arrête à la
-- première erreur ; tout est annulé à la fin.
\set ON_ERROR_STOP on
begin;

create function pg_temp.login(uid text) returns void language plpgsql as $$
begin
  execute 'set local role authenticated';
  perform set_config('request.jwt.claim.sub', uid, true);
end $$;
create function pg_temp.ok(condition boolean, label text) returns void language plpgsql as $$
begin
  if condition is not true then raise exception 'ÉCHEC : %', label; end if;
  raise notice 'ok : %', label;
end $$;
create function pg_temp.refused(command text, label text) returns void language plpgsql as $$
begin
  begin
    execute command;
  exception when insufficient_privilege or check_violation then
    raise notice 'ok : %', label; return;
  end;
  raise exception 'ÉCHEC : % (accepté)', label;
end $$;

insert into auth.users (id, email, raw_user_meta_data) values
  ('aaaaaaaa-0000-0000-0000-000000000000', 'a@test.fr', '{"full_name":"Alex"}'),
  ('bbbbbbbb-0000-0000-0000-000000000000', 'b@test.fr', '{}');

select pg_temp.login('aaaaaaaa-0000-0000-0000-000000000000');
insert into public.reports (category_id, health_status_id, location, color, description) values
  (1, 1, 'SRID=4326;POINT(2.3609 48.8623)', 'noir', 'à 900 m'),
  (1, 1, 'SRID=4326;POINT(-0.6478 51.8566)', 'noir', 'même somme lat+lon, 396 km'),
  (1, 1, 'SRID=4326;POINT(2.3522 49.8566)', 'noir', 'à 111 km');

select pg_temp.ok((select array_agg(description) from public.reports_within(48.8566, 2.3522, 1000))
  = array['à 900 m'], 'rayon de 1 km');
select pg_temp.ok((select array_agg(description) from public.reports_within(48.8566, 2.3522, 1000000))
  = array['à 900 m', 'à 111 km'], 'tri par distance et plafond de 200 km');
select pg_temp.ok((select author_name = 'Alex' and abs(latitude - 48.8623) < 1e-9 and abs(longitude - 2.3609) < 1e-9
  from public.report_details where description = 'à 900 m'), 'vue : auteur et position');
update public.reports set color = 'blanc' where description = 'à 900 m';
select pg_temp.ok((select color = 'blanc' from public.reports where description = 'à 900 m'), 'auteur : modification');
select pg_temp.refused($$update public.reports set author_id = 'bbbbbbbb-0000-0000-0000-000000000000'$$, 'changement d''auteur refusé');
select pg_temp.refused($$update public.reports set photo_path = 'bbbbbbbb-0000-0000-0000-000000000000/x.jpg'$$, 'photo d''un autre refusée');
select pg_temp.refused($$insert into public.categories (name) values ('x')$$, 'catégories en lecture seule');
select pg_temp.refused($$select email from auth.users$$, 'emails inaccessibles');
insert into storage.objects (bucket_id, name) values ('animals', 'aaaaaaaa-0000-0000-0000-000000000000/1.jpg');

select pg_temp.login('bbbbbbbb-0000-0000-0000-000000000000');
select pg_temp.ok((select count(*) = 3 from public.reports), 'autre utilisateur : lecture');
update public.reports set color = 'PIRATE';
select pg_temp.ok((select count(*) = 0 from public.reports where color = 'PIRATE'), 'autre utilisateur : modification sans effet');
delete from public.reports;
select pg_temp.ok((select count(*) = 3 from public.reports), 'autre utilisateur : suppression sans effet');
select pg_temp.refused($$insert into public.reports (author_id, category_id, health_status_id, location, color, description)
  values ('aaaaaaaa-0000-0000-0000-000000000000', 1, 1, 'SRID=4326;POINT(1 1)', 'x', 'x')$$, 'création au nom d''un autre refusée');
select pg_temp.refused($$insert into storage.objects (bucket_id, name) values ('animals', 'aaaaaaaa-0000-0000-0000-000000000000/2.jpg')$$, 'envoi chez un autre refusé');
delete from storage.objects;
select pg_temp.ok((select count(*) = 1 from storage.objects), 'photo d''un autre non supprimable');

set local role anon;
select set_config('request.jwt.claim.sub', '', true);
select pg_temp.refused($$select * from public.reports$$, 'visiteur : signalements');
select pg_temp.refused($$select * from public.report_details$$, 'visiteur : vue');
select pg_temp.refused($$select * from public.profiles$$, 'visiteur : profils');
select pg_temp.refused($$select * from public.reports_within(48, 2, 1000)$$, 'visiteur : recherche');

reset role;
delete from auth.users where email = 'a@test.fr';
select pg_temp.ok((select count(*) = 0 from public.reports), 'suppression du compte : signalements effacés');
rollback;
