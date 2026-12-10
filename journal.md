#journal entre claude et moi

ce fichier ne doit pas etre suivi ni modofier par claude
[Retour au RAEDME](README.md)


## étape 1
<!-- branche choix -->
Action :
on remplis "claude.md" avec nos choix d'instrument.
Encuite:
    claude
    /init
    => corriger
    -> ok cfo
    
## étape 2
<!-- branche docteur -->

Action:
    creation du fichier "jounal.md" qui va lister notre conversation avec claude
    /doctor
    => 1. répére tout
    =>2. mode manuel pour le moment


## étape 3
<!-- branche dévops -->

Action :
    installation des bundeles
    vich,
    liip,
    easy
    Admin 5,
    ux live/twig component,
    workflow,
    fixtures,
    foundry.

## étape 4
<!-- branche model-donnees -->
    action :
        5 entités :
        - User, Category (type d'instrument) et Product, avec le niveau et le slug que tu as validés ;
        - Order ;
        - OrderItem, une copie figée du produit au moment de l'achat.
        - Enums : OrderStatus (statut de commande) et ProductLevel (Débutant, Intermédiaire, Confirmé). Il y a aussi les repositories, un trait pour les dates de création et de modification, et une exception levée quand le stock est insuffisant.