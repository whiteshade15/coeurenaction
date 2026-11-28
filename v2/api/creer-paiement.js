/* POST /api/creer-paiement — crée un paiement SumUp (page de paiement hébergée par SumUp) et renvoie son adresse.
   Fonction serveur Vercel (Node 20+, aucune dépendance : fetch natif). Mise en service :
   1. Variables d'environnement chez l'hébergeur (jamais dans le code) :
        SUMUP_API_KEY        = clé secrète créée dans l'espace SumUp (Développeurs > Clés API)
        SUMUP_MERCHANT_CODE  = code marchand du compte SumUp (visible dans le profil)
        SITE_URL             = https://coeurenaction.org   (sans barre finale)
      Projet Vercel : dossier racine = v2.
   2. Dans data/site.json, mettre "paiementEnLigne": true puis relancer outils/build.py.
   Les dons mensuels ne passent pas par ici : le site propose un ordre permanent (virement automatique).
   Sécurité : tout ce qui vient du navigateur est revérifié (listes blanches, bornes, longueurs). Aucune donnée personnelle journalisée. */
const crypto = require("node:crypto");
const SITE = require("../data/site.json");

const API = "https://api.sumup.com/v0.1/checkouts";
const BASE = (process.env.SITE_URL || SITE.config.baseUrl).replace(/\/+$/, "");
const PROJETS = new Map(SITE.projets.map(p => [p.id, p]));
const TYPES = { sadaqa: "Sadaqa", zakat: "Zakat", "sadaqa-jariya": "Sadaqa jariya", parrainage: "Parrainage d'orphelin", "zakat-fitr": "Zakat al-fitr" };
const MOYENS = new Set(["bancontact", "carte"]); // le choix final se fait sur la page SumUp
const MIN = 2, MAX = 25000; // un minimum > 1 € limite le « card testing » (essais de cartes volées)

const texte = (v, max) => (typeof v === "string" ? v.replace(/[\u0000-\u001f\u007f<>]/g, "").trim().slice(0, max) : "");
const emailOk = v => typeof v === "string" && v.length <= 254 && /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v);
const erreur = (res, code, message) => res.status(code).json({ erreur: message });

module.exports = async (req, res) => {
  res.setHeader("Cache-Control", "no-store");
  if (req.method !== "POST") { res.setHeader("Allow", "POST"); return erreur(res, 405, "Méthode non autorisée."); }
  if (!String(req.headers["content-type"] || "").startsWith("application/json")) return erreur(res, 415, "Format attendu : JSON.");
  const origine = req.headers.origin;
  if (origine && new URL(BASE).origin !== origine) return erreur(res, 403, "Origine non autorisée.");

  let d;
  try { d = typeof req.body === "string" ? JSON.parse(req.body) : (req.body || {}); }
  catch { return erreur(res, 400, "Requête illisible."); }

  // --- validation stricte ---
  const type = d.type, projet = PROJETS.get(d.projet);
  if (!TYPES[type]) return erreur(res, 400, "Type de don inconnu.");
  if (!projet) return erreur(res, 400, "Projet inconnu.");
  if (type === "zakat" && !projet.zakat) return erreur(res, 400, "Ce projet n'est pas éligible à la zakat.");
  if (type === "parrainage" && projet.id !== "orphelins") return erreur(res, 400, "Le parrainage concerne le projet Orphelins.");
  if (d.frequence === "mensuel") return erreur(res, 400, "Le don mensuel se fait par ordre permanent.");
  if (!MOYENS.has(d.moyen)) return erreur(res, 400, "Moyen de paiement inconnu.");
  const montant = Math.round(Number(d.montant) * 100) / 100;
  if (!Number.isFinite(montant) || montant < MIN || montant > MAX) return erreur(res, 400, `Montant entre ${MIN} € et ${MAX} €.`);
  const prenom = texte(d.prenom, 60), nom = texte(d.nom, 60), email = String(d.email || "").trim().toLowerCase();
  if (!prenom || !nom || !emailOk(email)) return erreur(res, 400, "Prénom, nom et e-mail valides sont obligatoires.");
  if (!process.env.SUMUP_API_KEY || !process.env.SUMUP_MERCHANT_CODE) return erreur(res, 503, "Paiement en ligne indisponible. Faites un virement.");

  // Référence interne sans donnée personnelle ; elle encode type et projet pour le suivi comptable
  const ref = `CEA-${type}-${projet.id}-${crypto.randomUUID().slice(0, 8)}`.slice(0, 90);
  try {
    const r = await fetch(API, {
      method: "POST",
      headers: { Authorization: `Bearer ${process.env.SUMUP_API_KEY}`, "Content-Type": "application/json" },
      body: JSON.stringify({
        checkout_reference: ref,
        amount: montant,
        currency: "EUR",
        merchant_code: process.env.SUMUP_MERCHANT_CODE,
        description: `${TYPES[type]} – ${projet.titre}`.slice(0, 255),
        redirect_url: `${BASE}/merci.html?ref=${encodeURIComponent(ref)}`,
        return_url: `${BASE}/api/webhook-sumup`,
        hosted_checkout: { enabled: true }
      }),
      signal: AbortSignal.timeout(10000)
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok || !j.hosted_checkout_url) {
      console.error("creer-paiement", r.status, j && (j.error_code || j.message)); // jamais le corps de la requête
      return erreur(res, 502, "Le paiement n'a pas pu être créé. Réessayez ou faites un virement.");
    }
    // dédicace, e-mail, newsletter : à enregistrer dans la base de dons quand elle existera (pas chez SumUp)
    return res.status(200).json({ checkoutUrl: j.hosted_checkout_url });
  } catch (e) {
    console.error("creer-paiement", e && e.name);
    return erreur(res, 502, "Le paiement n'a pas pu être créé. Réessayez ou faites un virement.");
  }
};
