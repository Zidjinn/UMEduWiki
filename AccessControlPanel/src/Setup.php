<?php
/*
 * Copyright (c) 2011-2013 University of Macau
 * Licensed under the Educational Community License, Version 2.0 (see ../LICENSE).
 * Modified in 2026 for MediaWiki 1.43+ (version 1.1.2): rewritten, same database tables.
 */
namespace AccessControlPanel;

use MediaWiki\Context\RequestContext;
use MediaWiki\MediaWikiServices;
use MediaWiki\Permissions\PermissionManager;

class Setup {
	/** Déclare les noms des espaces : sur 1.47, $wgExtraNamespaces est lu trop tôt pour venir de la base. */
	public static function onCanonicalNamespaces( array &$namespaces ): void {
		$dbr = MediaWikiServices::getInstance()->getConnectionProvider()->getReplicaDatabase();
		if ( !$dbr->tableExists( 'tw_namespaces', __METHOD__ ) ) {
			return;
		}
		foreach ( $dbr->newSelectQueryBuilder()->select( [ 'tw_ns_number', 'tw_ns_name' ] )->from( 'tw_namespaces' )->caller( __METHOD__ )->fetchResultSet() as $r ) {
			$namespaces[(int)$r->tw_ns_number] = $r->tw_ns_name;
		}
	}

	/**
	 * Inclusion d'une page privée : seulement depuis une page du même espace, et pour qui peut la lire.
	 * La vérification du lecteur est nécessaire : Special:ExpandTemplates et l'API laissent choisir le titre de contexte.
	 */
	public static function onBeforeParserFetchTemplateRevisionRecord( $context, $title, &$skip, &$revision ): void {
		static $private = null;
		if ( $private === null ) {
			$private = [];
			self::onCanonicalNamespaces( $private );
		}
		if ( !isset( $private[$title->getNamespace()] ) ) {
			return;
		}
		if ( $context && $context->getNamespace() === $title->getNamespace() ) {
			$pm = MediaWikiServices::getInstance()->getPermissionManager();
			$user = RequestContext::getMain()->getUser();
			if ( PHP_SAPI === 'cli' || $pm->userCan( 'read', $user, $title, PermissionManager::RIGOR_QUICK ) ) {
				return;
			}
		}
		$skip = true;
	}

	/** Lit les tables et applique les droits. Une erreur SQL bloque le wiki plutôt que d'ouvrir les espaces. */
	public static function init(): void {
		global $wgGroupPermissions, $wgNamespacePermissionLockdown;
		$dbr = MediaWikiServices::getInstance()->getConnectionProvider()->getReplicaDatabase();
		if ( !$dbr->tableExists( 'tw_namespaces', __METHOD__ ) ) {
			return;
		}
		foreach ( $dbr->newSelectQueryBuilder()->select( 'tw_grp_name' )->from( 'tw_groups' )->caller( __METHOD__ )->fetchFieldValues() as $g ) {
			$wgGroupPermissions[$g]['read'] = true;
		}
		foreach ( $dbr->newSelectQueryBuilder()->select( [ 'tw_ns_number' ] )->from( 'tw_namespaces' )->caller( __METHOD__ )->fetchResultSet() as $r ) {
			$ns = (int)$r->tw_ns_number;
			// Comme à l'origine : les administrateurs ont toujours accès.
			$wgNamespacePermissionLockdown[$ns]['read'] = [ 'sysop' ];
			$wgNamespacePermissionLockdown[$ns]['edit'] = [ 'sysop' ];
		}
		foreach ( $dbr->newSelectQueryBuilder()->select( [ 'tw_ns_number', 'tw_privilege', 'tw_priv_group' ] )->from( 'tw_privileges' )->caller( __METHOD__ )->fetchResultSet() as $r ) {
			$wgNamespacePermissionLockdown[(int)$r->tw_ns_number][$r->tw_privilege][] = $r->tw_priv_group;
		}
	}
}
