import './stimulus_bootstrap.js';
/*
 * Point d'entrée JavaScript de l'application (chargé via importmap('app') dans base.html.twig).
 * Le CSS est compilé par Tailwind (tailwind:build) puis servi par AssetMapper.
 * Il est chargé par une balise <link> dans base.html.twig, PAS par un import ici : AssetMapper
 * remplacerait l'import par un module « data:application/javascript, » refusé par la CSP
 * (script-src sans data:), ce qui bloquerait tout le graphe de modules (Stimulus, Live, Turbo).
 */
