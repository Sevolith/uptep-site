-- Fixtures de développement UNIQUEMENT (données fictives, ne jamais appliquer en production).
-- Compte de connexion des fixtures : mot de passe « Fixture-2026-dev! ».
-- Application : docker compose exec -T db psql -U postgres -d uptep -f /fixtures.sql
--                docker compose exec -T db psql -U postgres -d fzzz -f /fixtures-fzzz.sql

BEGIN;

-- Comptes membres (le compte admin existe déjà, créé par bin/account.php).
INSERT INTO users(username,display_name,password_hash,role,status,must_change_password,is_chef,is_chaine,game_player_id,session_version,discord_login_id) VALUES
 ('chef1','Chef Un','$argon2id$v=19$m=65536,t=4,p=1$ME9oSXVHLmJBc3c4TnpHVQ$XEA5sBr0LEzoXoTGsDmTxMNTE1Wf67S2VaICqTQGQEc','member','active',false,true,true,3001,1,900000001),
 ('membre1','Membre Un','$argon2id$v=19$m=65536,t=4,p=1$ME9oSXVHLmJBc3c4TnpHVQ$XEA5sBr0LEzoXoTGsDmTxMNTE1Wf67S2VaICqTQGQEc','member','active',false,false,true,3002,1,900000002),
 ('membre2','Membre Deux','$argon2id$v=19$m=65536,t=4,p=1$ME9oSXVHLmJBc3c4TnpHVQ$XEA5sBr0LEzoXoTGsDmTxMNTE1Wf67S2VaICqTQGQEc','member','active',false,false,false,3003,1,900000003)
ON CONFLICT DO NOTHING;

-- Chaîne : grades et associations Discord.
INSERT INTO chaine_members(server,player_id,grade,sort_order,pseudo,iddiscord) VALUES
 ('s5',3001,'Chasseur',1,'ChefUn',900000001),
 ('s5',3002,'Passeur',2,'MembreUn',900000002),
 ('s5',3003,'A flooder',null,'MembreDeux',900000003),
 ('s5',3004,'Grenier',1,'GrenierUn',900000004)
ON CONFLICT DO NOTHING;

-- Un lot de floods déclarés (batch) et des floods à venir répartis sur les prochains jours.
INSERT INTO bot_flood_batches(commande_id,payload_hash,response) VALUES ('fixture-lot-1','fixture','{}') ON CONFLICT DO NOTHING;
INSERT INTO floods(commande_id,ordinal,sender_id,sender_pseudo,sender_discord,target_id,target_pseudo,target_discord,location,troops,arrival_at,captured_at,created_at) VALUES
 ('fixture-lot-1',1,3001,'ChefUn',900000001,3003,'MembreDeux',900000003,'Terrain de chasse','1 000 000,500 000',now()+interval '5 hours',now(),now()),
 ('fixture-lot-1',2,3002,'MembreUn',900000002,3004,'GrenierUn',900000004,'Dôme',null,now()+interval '9 hours',now(),now()),
 ('fixture-lot-1',3,3001,'ChefUn',900000001,3009,'GrosseCible',null,'Loge','2 500 000',now()+interval '26 hours',now(),now()),
 ('fixture-lot-1',4,3003,'MembreDeux',900000003,3001,'ChefUn',900000001,'Terrain de chasse',null,now()+interval '30 hours',now(),now());

-- Chasses déclarées : font monter le TDC du chasseur avant certains floods.
INSERT INTO script_hunts(player_id,user_id,area,arrival_at,source) VALUES
 (3001,(SELECT id FROM users WHERE username='admin'),4000,now()+interval '4 hours','userscript'),
 (3003,(SELECT id FROM users WHERE username='membre2'),1500,now()+interval '8 hours','discord'),
 (3002,(SELECT id FROM users WHERE username='membre1'),300,now()+interval '50 hours','userscript');

-- Demandes de convois et convois effectués (un arrivé aujourd’hui, un prévu).
INSERT INTO demandes_convois(iddemandeur,pseudo_demandeur,discord_demandeur,nbpomme_original,nbpomme_restant,nbmateriaux_original,nbmateriaux_restant,valide,idvalidateur,pseudo_validateur,discord_validateur,date_demande,date_validation,fini,date_fin,objet,niveau) VALUES
 (3002,'MembreUn',900000002,500000,0,200000,0,true,3001,'ChefUn',900000001,now()-interval '2 hours',now()-interval '1 hour',true,now()-interval '1 hour','Convoi test livré',42),
 (3003,'MembreDeux',900000003,800000,800000,300000,300000,true,3001,'ChefUn',900000001,now()-interval '30 minutes',now()-interval '20 minutes',false,null,'Convoi test à venir',7);
INSERT INTO convois_effectues(iddemande,idenvoyeur,pseudo_envoyeur,discord_envoyeur,nbpomme,nbmateriaux,date_convoi,date_arrivee) VALUES
 ((SELECT id FROM demandes_convois WHERE pseudo_demandeur='MembreUn' AND fini),3001,'ChefUn',900000001,500000,200000,now()-interval '3 hours',now()-interval '1 hour');

COMMIT;

-- Association du compte admin à un joueur UPTEP (comme le ferait un administrateur).
UPDATE users SET game_player_id=3000, discord_login_id=900000000 WHERE username='admin';
INSERT INTO chaine_members(server,player_id,grade,pseudo,iddiscord) VALUES ('s5',3000,'Chasseur',null,900000000) ON CONFLICT DO NOTHING;
