/* POST /api/webhook-sumup — SumUp prévient ici quand le statut d'un paiement change.
   SumUp n'envoie que l'identifiant du paiement : on relit TOUJOURS le paiement chez SumUp avec notre clé.
   Une fausse notification (identifiant inventé ou d'un autre compte) échoue donc à la relecture et ne change rien.
   À brancher plus tard : enregistrement du don (base de données), reçu par e-mail, jauges des projets. */
const API = "https://api.sumup.com/v0.1/checkouts/";

module.exports = async (req, res) => {
  if (req.method !== "POST") { res.setHeader("Allow", "POST"); return res.status(405).end(); }
  let b = req.body;
  if (typeof b === "string") { try { b = JSON.parse(b); } catch { b = {}; } }
  const id = b && b.id;
  if (typeof id !== "string" || !/^[A-Za-z0-9-]{8,64}$/.test(id)) return res.status(400).end();

  let c;
  try {
    const r = await fetch(API + encodeURIComponent(id), {
      headers: { Authorization: `Bearer ${process.env.SUMUP_API_KEY}` }, signal: AbortSignal.timeout(10000)
    });
    if (!r.ok) return res.status(r.status === 404 ? 404 : 502).end(); // inconnu de notre compte : ignoré
    c = await r.json();
  } catch { return res.status(502).end(); } // SumUp réessaiera

  if (!c || c.merchant_code !== process.env.SUMUP_MERCHANT_CODE || !String(c.checkout_reference || "").startsWith("CEA-")) {
    return res.status(404).end(); // pas un don de ce site
  }
  // TODO association : si c.status === "PAID", enregistrer { id, référence, montant } et envoyer le reçu.
  console.log("webhook", c.checkout_reference, c.status); // référence et statut seulement, aucune donnée personnelle
  return res.status(200).end();
};
