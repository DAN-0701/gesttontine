<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;

/**
 * Fournisseur d'utilisateurs qui ignore le filtre d'association pendant
 * l'authentification.
 *
 * Le trait BelongsToAssociation applique un scope global filtrant les
 * utilisateurs sur l'association courante. En mode assistance, le contexte
 * devient l'association assistée : sans cette exception, le Super
 * Administrateur (association_id null) ne serait plus retrouvé lors du
 * rechargement de sa session et serait déconnecté juste après son entrée
 * en assistance.
 *
 * Le scope reste actif pour toutes les autres requêtes de l'application.
 */
class AssociationAwareUserProvider extends EloquentUserProvider
{
    protected function newModelQuery($model = null)
    {
        return parent::newModelQuery($model)
            ->withoutGlobalScope('association_filter');
    }
}
