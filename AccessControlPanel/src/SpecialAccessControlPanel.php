<?php
/*
 * Copyright (c) 2011-2013 University of Macau
 * Licensed under the Educational Community License, Version 2.0 (see ../LICENSE).
 * Modified in 2026 for MediaWiki 1.43+ (version 1.1.2): rewritten, same database tables.
 */
namespace AccessControlPanel;

use MediaWiki\HTMLForm\HTMLForm;
use MediaWiki\MediaWikiServices;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Status\Status;
use MediaWiki\User\UserGroupMembership;

/** Panneau des espaces privés. HTMLForm vérifie le jeton anti-CSRF de chaque envoi. */
class SpecialAccessControlPanel extends SpecialPage {
	public function __construct() {
		parent::__construct( 'AccessControlPanel' );
	}

	public function getRestriction(): string {
		return 'protect';
	}

	public function getDescription() {
		return $this->msg( 'rawmessage', 'Espaces privés' );
	}

	protected function getGroupName() {
		return 'users';
	}

	private function db() {
		return MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase();
	}

	/** @return array<string,int> nom => numéro de l'espace principal */
	private function spaces(): array {
		$out = [];
		$db = $this->db();
		foreach ( $db->newSelectQueryBuilder()->select( 'tw_grp_name' )->from( 'tw_groups' )->orderBy( 'tw_grp_name' )->caller( __METHOD__ )->fetchFieldValues() as $g ) {
			$n = $db->newSelectQueryBuilder()->select( 'tw_ns_number' )->from( 'tw_namespaces' )->where( [ 'tw_ns_name' => $g ] )->caller( __METHOD__ )->fetchField();
			if ( $n !== false ) {
				$out[$g] = (int)$n;
			}
		}
		return $out;
	}

	public function execute( $par ) {
		$this->setHeaders();
		$this->checkPermissions();
		$this->checkReadOnly();
		$spaces = $this->spaces();
		$names = array_combine( array_keys( $spaces ), array_keys( $spaces ) );
		$out = $this->getOutput();

		$this->form( 'creer', 'Créer un espace privé', 'Créer', [
			'nom' => [ 'type' => 'text', 'label' => 'Nom (lettres, chiffres, _)', 'required' => true ],
		], [ $this, 'onCreate' ] );

		if ( !$spaces ) {
			return;
		}

		$this->form( 'membre', 'Membres', 'Appliquer', [
			'user' => [ 'type' => 'user', 'label' => 'Utilisateur', 'exists' => true, 'required' => true ],
			'groupe' => [ 'type' => 'select', 'label' => 'Groupe', 'options' => $names ],
			'action' => [ 'type' => 'radio', 'label' => 'Action', 'options' => [ 'Ajouter' => 'add', 'Retirer' => 'remove' ], 'default' => 'add' ],
		], [ $this, 'onMember' ] );

		$this->form( 'droit', 'Ouvrir un espace à un autre groupe', 'Appliquer', [
			'groupe' => [ 'type' => 'select', 'label' => 'Le groupe', 'options' => $names + [ 'Tout le monde' => '*', 'Utilisateurs connectés' => 'user' ] ],
			'droit' => [ 'type' => 'select', 'label' => 'peut', 'options' => [ 'lire' => 'read', 'modifier' => 'edit' ] ],
			'espace' => [ 'type' => 'select', 'label' => 'les pages de', 'options' => $names ],
			'action' => [ 'type' => 'radio', 'label' => 'Action', 'options' => [ 'Accorder' => 'add', 'Retirer' => 'remove' ], 'default' => 'add' ],
		], [ $this, 'onRight' ] );

		$db = $this->db();
		$html = "== Situation ==\n{| class=\"wikitable\"\n! Espace !! Lecture !! Modification !! Membres\n";
		foreach ( $spaces as $g => $ns ) {
			$r = [ 'read' => [], 'edit' => [] ];
			foreach ( $db->newSelectQueryBuilder()->select( [ 'tw_privilege', 'tw_priv_group' ] )->from( 'tw_privileges' )->where( [ 'tw_ns_number' => $ns ] )->caller( __METHOD__ )->fetchResultSet() as $p ) {
				$r[$p->tw_privilege][] = $p->tw_priv_group;
			}
			$count = $db->newSelectQueryBuilder()->select( 'COUNT(*)' )->from( 'user_groups' )->where( [ 'ug_group' => $g ] )->caller( __METHOD__ )->fetchField();
			$html .= "|-\n| $g || " . implode( ', ', $r['read'] ) . ' || ' . implode( ', ', $r['edit'] ) . " || [[Special:ListUsers/$g|$count]]\n";
		}
		$out->addWikiTextAsInterface( $html . "|}\nLes administrateurs ont accès à tous les espaces." );
	}

	private function form( string $id, string $title, string $button, array $fields, callable $cb ): void {
		HTMLForm::factory( 'ooui', $fields, $this->getContext() )
			->setFormIdentifier( $id )
			->setWrapperLegend( $title )
			->setSubmitText( $button )
			->setSubmitCallback( $cb )
			->show();
	}

	private function done( string $text ) {
		$this->getOutput()->addHTML( '<p><strong>' . htmlspecialchars( $text ) . '</strong> Rechargez la page pour voir la situation à jour.</p>' );
		return true;
	}

	public function onCreate( array $d ) {
		$name = str_replace( ' ', '_', trim( $d['nom'] ) );
		$lang = MediaWikiServices::getInstance()->getContentLanguage();
		if ( !preg_match( '/^\p{L}[\p{L}\p{N}_]{1,40}$/u', $name ) ) {
			return Status::newFatal( 'rawmessage', 'Nom refusé.' );
		}
		$reserved = [ 'sysop', 'bureaucrat', 'bot', 'user', 'autoconfirmed' ];
		if ( $lang->getNsIndex( $name ) !== false || in_array( $name, $reserved, true ) || isset( $this->spaces()[$name] ) ) {
			return Status::newFatal( 'rawmessage', 'Ce nom est déjà utilisé.' );
		}
		$db = $this->db();
		$max = (int)$db->newSelectQueryBuilder()->select( 'MAX(tw_ns_number)' )->from( 'tw_namespaces' )->caller( __METHOD__ )->fetchField();
		$used = MediaWikiServices::getInstance()->getNamespaceInfo()->getCanonicalNamespaces();
		$ns = max( 100, $max + 1 );
		$ns += $ns % 2;
		while ( isset( $used[$ns] ) || isset( $used[$ns + 1] ) ) {
			$ns += 2;
		}
		$db->startAtomic( __METHOD__ );
		$db->newInsertQueryBuilder()->insertInto( 'tw_groups' )->row( [ 'tw_grp_name' => $name ] )->caller( __METHOD__ )->execute();
		foreach ( [ $ns => $name, $ns + 1 => $name . '_talk' ] as $n => $label ) {
			$db->newInsertQueryBuilder()->insertInto( 'tw_namespaces' )->row( [ 'tw_ns_number' => $n, 'tw_ns_name' => $label ] )->caller( __METHOD__ )->execute();
			foreach ( [ 'read', 'edit' ] as $right ) {
				$db->newInsertQueryBuilder()->insertInto( 'tw_privileges' )->row( [ 'tw_ns_number' => $n, 'tw_privilege' => $right, 'tw_priv_group' => $name ] )->caller( __METHOD__ )->execute();
			}
		}
		$db->endAtomic( __METHOD__ );
		return $this->done( "Espace « $name » créé." );
	}

	public function onMember( array $d ) {
		if ( !isset( $this->spaces()[$d['groupe']] ) ) {
			return false;
		}
		$services = MediaWikiServices::getInstance();
		$user = $services->getUserFactory()->newFromName( $d['user'] );
		$ugm = $services->getUserGroupManager();
		if ( $d['action'] === 'add' ) {
			$ugm->addUserToGroup( $user, $d['groupe'] );
		} else {
			$ugm->removeUserFromGroup( $user, $d['groupe'] );
		}
		return $this->done( 'Membres mis à jour.' );
	}

	public function onRight( array $d ) {
		$spaces = $this->spaces();
		if ( !isset( $spaces[$d['espace']] ) || !in_array( $d['droit'], [ 'read', 'edit' ], true ) ) {
			return false;
		}
		$db = $this->db();
		foreach ( [ $spaces[$d['espace']], $spaces[$d['espace']] + 1 ] as $n ) {
			$row = [ 'tw_ns_number' => $n, 'tw_privilege' => $d['droit'], 'tw_priv_group' => $d['groupe'] ];
			if ( $d['action'] === 'add' ) {
				$db->newInsertQueryBuilder()->insertInto( 'tw_privileges' )->ignore()->row( $row )->caller( __METHOD__ )->execute();
			} else {
				$db->newDeleteQueryBuilder()->deleteFrom( 'tw_privileges' )->where( $row )->caller( __METHOD__ )->execute();
			}
		}
		return $this->done( 'Droits mis à jour.' );
	}
}
