<?php
/****************************/
/*  Class Service_Annuaire
        Cette classe permet la mise à jour de la liste des étudiants
        à partir de l'API ScoDoc

        Elle est alternative à service_annuaire_LDAP.class.php :
        pour l'utiliser, régler $update_lists_source sur 'scodoc'
        dans config/config.php

        Seule la liste des étudiants (liste_etu.txt) est mise à jour
        depuis ScoDoc : les listes de personnel (liste_ens.txt,
        liste_biat.txt) doivent rester maintenues par LDAP ou manuellement.

        La méthode attendue est :
            - Service_Annuaire::updateLists()

/****************************/

class Service_Annuaire{

	/* Garde-fou : si la liste générée contient moins de la moitié des
	   entrées du fichier existant, elle n'est pas écrite. Protection
	   contre une API ScoDoc en erreur qui produirait une liste tronquée
	   et verrouillerait l'accès à la passerelle pour les étudiants */
	const SEUIL_MINIMUM = 0.5;

	/****************************************************/
	/* updateLists() 
		Mise à jour de la liste des étudiants autorisés à se connecter
		(data/annuaires/liste_etu.txt, format nip:email institutionnel)
		à partir de l'API ScoDoc

		- Traite les départements visibles uniquement
		- etat=I : les étudiants démissionnaires sont exclus
		- Ignore les étudiants sans NIP ou sans email dans ScoDoc
		- Dédoublonne par NIP (un étudiant peut apparaître dans
		  plusieurs semestres)
		- De septembre à décembre, inclut également l'année scolaire
		  précédente (récupération de relevé de notes)

	*/
	/****************************************************/
	public static function updateLists(){
		global $Config;
		global $path;

		if(!isset($path) || $path == ''){
			$path = realpath($_SERVER['DOCUMENT_ROOT'] . '/..');
		}

		/* La récupération peut nécessiter de nombreux appels à l'API */
		set_time_limit(1800);

		if($Config->multi_scodoc) {
			self::aborter("La source ScoDoc ne gère pas le mode multi_scodoc (aucune correspondance composante/département ScoDoc). Remettre \$update_lists_source sur 'ldap' dans config/config.php.");
		}

		$token = self::getScodocToken();

		$data_dep = self::scodocGet($token, "/departements");
		if($data_dep === null) {
			self::aborter("Impossible de récupérer les départements depuis l'API ScoDoc");
		}

		$etudiants = [];	// nip => email institutionnel complet
		$ignores = 0;		// étudiants sans NIP ou sans email dans ScoDoc

		foreach(self::calculerAnneesAScolaires() as $as) {
			self::info("Année scolaire $as");

			foreach($data_dep as $dep) {
				if(($dep['visible'] ?? false) !== true) { continue; }

				$acronym = $dep['acronym'] ?? '';
				if($acronym == '') { continue; }
				self::info("Département $acronym");

				$data_sem = self::scodocGet($token, "/formsemestres/query?dept_acronym=" . urlencode($acronym) . "&annee_scolaire=$as");
				if($data_sem === null) {
					self::aborter("Impossible de récupérer les semestres du département $acronym");
				}

				foreach($data_sem as $sem) {
					$id_sem = $sem['id'] ?? '';
					if($id_sem == '') { continue; }

					/* etat=I : étudiants inscrits uniquement, les démissionnaires sont exclus */
					$data_users = self::scodocGet($token, "/formsemestre/$id_sem/etudiants/long/query?etat=I");
					if($data_users === null) {
						self::aborter("Impossible de récupérer les étudiants du semestre $id_sem");
					}

					foreach($data_users as $user) {
						$nip = trim($user['code_nip'] ?? '');

						/* L'email institutionnel est conservé en entier : c'est lui que
			   le CAS renvoie à l'authentification ($CAS_return_type = 'idCAS')
			   et Annuaire::getStudentNumberFromIdCAS() compare la deuxième
			   colonne du fichier à cet identifiant */
						$email = trim($user['adresses'][0]['email'] ?? '');

						/* NIP et email sont tous les deux obligatoires : sans email,
			   l'étudiant ne peut pas être associé à son identifiant CAS ;
			   sans NIP, aucune donnée ScoDoc ne peut lui être rattachée */
						if($nip === '' || $email === '') {
							$ignores++;
							continue;
						}

						/* Dédoublonnage par NIP (présent en S1 et S2 par exemple) */
						$etudiants[$nip] = $email;
					}
				}
			}
		}

		$file = "$path/data/annuaires/liste_etu.txt";

		if(count($etudiants) === 0) {
			self::aborter("Aucun étudiant récupéré depuis ScoDoc : la liste existante n'est pas écrasée");
		}

		/* Garde-fou : une liste anormalement plus petite que l'existante
	   n'est pas écrite (voir SEUIL_MINIMUM) */
		if(file_exists($file)) {
			$nb_existant = count(file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
			if($nb_existant > 0 && count($etudiants) < $nb_existant * self::SEUIL_MINIMUM) {
				self::aborter("La liste générée (" . count($etudiants) . " étudiants) est anormalement petite devant la liste existante ($nb_existant) : elle n'est pas écrite. Vérifier les données ScoDoc (départements visibles, semestres, adresses) avant de réessayer.");
			}
		}

		ksort($etudiants);

		$output = '';
		foreach($etudiants as $nip => $email) {
			$output .= "$nip:$email\n";
		}

		if(file_put_contents($file, $output) === false) {
			self::aborter("Fichier non enregistré");
		}

		$resume = count($etudiants) . " étudiants écrits dans $file";
		if($ignores > 0) {
			$resume .= " ($ignores étudiants ignorés : NIP ou email manquant dans ScoDoc)";
		}
		self::info($resume);

		return ['result' => "OK", 'detail' => $resume];
	}

	/****************************************************/
	/* calculerAnneesAScolaires()
		Années ScoDoc à prendre en compte.

		Une année scolaire débute en septembre et porte le nom de
		l'année civile de la rentrée : octobre 2026 → année 2026.

		- Janvier à août : année scolaire en cours uniquement
		- Septembre à décembre : année précédente + année en cours,
		  pour que les étudiants de l'année précédente puissent encore
		  se connecter (récupération de relevé de notes)
	*/
	/****************************************************/
	private static function calculerAnneesAScolaires(){
		$annee = (int) date('Y');
		$mois = (int) date('n');

		$annee_scolaire = ($mois >= 9) ? $annee : $annee - 1;

		if($mois >= 9) {
			return [$annee_scolaire - 1, $annee_scolaire];
		}
		return [$annee_scolaire];
	}

	/****************************************************/
	/* getScodocToken()
		Récupère un jeton d'accès à l'API ScoDoc
		(mêmes identifiants que la classe Scodoc :
		$Config->scodoc_login / $Config->scodoc_psw)
	*/
	/****************************************************/
	private static function getScodocToken(){
		global $Config;

		$url = $Config->scodoc_url . '/api/tokens';

		$ch = curl_init($url);
		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_POST => true,
			CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
			CURLOPT_USERPWD => $Config->scodoc_login . ':' . $Config->scodoc_psw,
			/* Comme la classe Scodoc : le serveur ScoDoc peut ne pas
			   avoir de certificat valide */
			CURLOPT_SSL_VERIFYPEER => false,
			CURLOPT_SSL_VERIFYHOST => false,
		]);

		$response = curl_exec($ch);
		$erreur = curl_errno($ch);
		curl_close($ch);

		if($response === false || $erreur !== 0) {
			self::aborter("Connexion à l'API ScoDoc impossible ($url)");
		}

		$body = json_decode($response, true);
		$token = $body['token'] ?? '';
		if($token === '') {
			self::aborter("Jeton ScoDoc vide : vérifier \$scodoc_login et \$scodoc_psw dans config/config.php");
		}

		return $token;
	}

	/****************************************************/
	/* scodocGet()
		GET authentifié sur l'API ScoDoc.
		Retourne le JSON décodé (tableau) ou null en cas d'échec
	*/
	/****************************************************/
	private static function scodocGet($token, $query){
		global $Config;

		$ch = curl_init($Config->scodoc_url . '/api' . $query);
		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_SSL_VERIFYPEER => false,
			CURLOPT_SSL_VERIFYHOST => false,
			CURLOPT_HTTPHEADER => ["Authorization: Bearer $token"],
		]);

		$response = curl_exec($ch);
		$erreur = curl_errno($ch);
		$http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if($response === false || $erreur !== 0 || $http >= 400) {
			return null;
		}

		$decoded = json_decode($response, true);
		return is_array($decoded) ? $decoded : null;
	}

	/****************************************************/
	/* info()
		Message de progression, affiché uniquement en CLI (cron) :
		en contexte web, la réponse de data.php est du JSON et
		tout echo le corromprait
	*/
	/****************************************************/
	private static function info($msg){
		if(PHP_SAPI === 'cli') {
			echo "$msg\n";
		}
	}

	/****************************************************/
	/* aborter()
		Interrompt le script avec un message d'erreur.
		returnError() n'existe qu'en contexte web (data.php),
		la mise à jour des listes peut aussi se faire par cron (CLI)
	*/
	/****************************************************/
	private static function aborter($msg){
		if(function_exists('returnError')) {
			returnError($msg);
		}
		echo "ERREUR : $msg\n";
		exit(1);
	}
};