-- Fixtures fzzz de développement UNIQUEMENT (données fictives, ne jamais appliquer en production).
-- Application : docker compose exec -T db psql -U postgres -d fzzz -f /fixtures-fzzz.sql
BEGIN;
INSERT INTO alliances(server,tag,name,players_count,total_field,total_building_score,total_technology_score,total_trophy_score,diplomacy,export_version,imported_at) VALUES
 ('s5','UPTEP','Union des Petites Fourmis Epiques',4,35000,400000,120000,9000,'[]','fx1',now()-interval '1 day'),
 ('s5','AUTRE','Alliance Test',1,45000,500000,200000,12000,'[]','fx1',now()-interval '1 day')
ON CONFLICT DO NOTHING;
INSERT INTO players(server,player_id,pseudo,alliance_tag,x,y,field,building_score,technology_score,trophy_score,on_holiday,is_banned,is_present,export_version,imported_at) VALUES
 ('s5',3001,'ChefUn','UPTEP',10,10,10000,120000,40000,3000,false,false,true,'fx1',now()-interval '1 day'),
 ('s5',3002,'MembreUn','UPTEP',20,20,8000,90000,30000,2500,false,false,true,'fx1',now()-interval '1 day'),
 ('s5',3003,'MembreDeux','UPTEP',30,30,5000,60000,20000,1800,false,false,true,'fx1',now()-interval '1 day'),
 ('s5',3004,'GrenierUn','UPTEP',40,40,12000,110000,35000,2700,false,false,true,'fx1',now()-interval '1 day'),
 ('s5',3009,'GrosseCible','AUTRE',50,50,45000,500000,200000,12000,false,false,true,'fx1',now()-interval '1 day')
ON CONFLICT DO NOTHING;
COMMIT;
INSERT INTO players(server,player_id,pseudo,alliance_tag,x,y,field,building_score,technology_score,trophy_score,on_holiday,is_banned,is_present,export_version,imported_at) VALUES ('s5',3000,'AdminZero','UPTEP',5,5,20000,200000,60000,5000,false,false,true,'fx1',now()-interval '1 day') ON CONFLICT DO NOTHING;
