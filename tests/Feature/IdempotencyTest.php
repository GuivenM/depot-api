<?php

namespace Tests\Feature;

use Illuminate\Support\Str;
use Tests\TenantTestCase;

/**
 * L'app mobile peut renvoyer une opération après une coupure : avec le même uuid,
 * rien n'est rejoué et le résultat déjà enregistré est rendu.
 */
class IdempotencyTest extends TenantTestCase
{
    public function test_une_entree_de_stock_renvoyee_n_est_comptee_qu_une_fois(): void
    {
        $t = $this->makeTenant('depot-idem-1');
        $p = $this->makeProduct($t, [], crates: 10);
        $bpc = (int) $p->bottles_per_crate;
        $before = $this->stockOf($t, $p->id);
        $uuid = (string) Str::uuid();
        $body = ['product_id' => $p->id, 'crates' => 2, 'uuid' => $uuid];

        $first = $this->asRole($t, 'magasinier')->postJson('/api/v1/stock/receipts', $body)->assertCreated();
        $again = $this->asRole($t, 'magasinier')->postJson('/api/v1/stock/receipts', $body)->assertOk();

        $this->assertEquals($first->json('movement.id'), $again->json('movement.id'));
        $this->assertEquals($before + 2 * $bpc, $this->stockOf($t, $p->id));
    }

    public function test_une_casse_renvoyee_n_est_comptee_qu_une_fois(): void
    {
        $t = $this->makeTenant('depot-idem-2');
        $p = $this->makeProduct($t, [], crates: 10);
        $before = $this->stockOf($t, $p->id);
        $body = ['product_id' => $p->id, 'type' => 'casse', 'bottles' => 5, 'uuid' => (string) Str::uuid()];

        $this->asRole($t, 'magasinier')->postJson('/api/v1/stock/adjustments', $body)->assertCreated();
        $this->asRole($t, 'magasinier')->postJson('/api/v1/stock/adjustments', $body)->assertOk();

        $this->assertEquals($before - 5, $this->stockOf($t, $p->id));
    }

    public function test_sans_uuid_le_comportement_reste_inchange(): void
    {
        $t = $this->makeTenant('depot-idem-3');
        $p = $this->makeProduct($t, [], crates: 10);
        $bpc = (int) $p->bottles_per_crate;
        $before = $this->stockOf($t, $p->id);

        $this->asRole($t)->postJson('/api/v1/stock/receipts', ['product_id' => $p->id, 'crates' => 1])->assertCreated();
        $this->asRole($t)->postJson('/api/v1/stock/receipts', ['product_id' => $p->id, 'crates' => 1])->assertCreated();

        $this->assertEquals($before + 2 * $bpc, $this->stockOf($t, $p->id));
    }

    public function test_une_depense_renvoyee_n_est_comptee_qu_une_fois(): void
    {
        $t = $this->makeTenant('depot-idem-4');
        $this->openCash($t, 'gerant', 50000);
        $body = ['category' => 'Transport', 'amount' => 2000, 'uuid' => (string) Str::uuid()];

        $first = $this->asRole($t)->postJson('/api/v1/cash/expenses', $body)->assertCreated();
        $again = $this->asRole($t)->postJson('/api/v1/cash/expenses', $body)->assertOk();

        $this->assertEquals($first->json('id'), $again->json('id'));
        $current = $this->asRole($t)->getJson('/api/v1/cash/current')->assertOk();
        $this->assertEquals(2000, $current->json('summary.expenses'));
    }

    public function test_l_ouverture_et_la_cloture_de_caisse_renvoyees_rendent_le_meme_resultat(): void
    {
        $t = $this->makeTenant('depot-idem-5');
        $open = ['opening_amount' => 10000, 'uuid' => (string) Str::uuid()];

        $a = $this->asRole($t)->postJson('/api/v1/cash/open', $open)->assertCreated();
        $b = $this->asRole($t)->postJson('/api/v1/cash/open', $open)->assertOk();
        $this->assertEquals($a->json('session.id'), $b->json('session.id'));

        $close = ['counted_cash' => 10000, 'uuid' => (string) Str::uuid()];
        $c = $this->asRole($t)->postJson('/api/v1/cash/close', $close)->assertOk();
        $d = $this->asRole($t)->postJson('/api/v1/cash/close', $close)->assertOk();
        $this->assertEquals($c->json('session.id'), $d->json('session.id'));
    }

    public function test_un_uuid_invalide_est_refuse(): void
    {
        $t = $this->makeTenant('depot-idem-6');
        $p = $this->makeProduct($t, [], crates: 1);

        $this->asRole($t)->postJson('/api/v1/stock/receipts', ['product_id' => $p->id, 'crates' => 1, 'uuid' => 'pas-un-uuid'])
            ->assertUnprocessable();
    }
}
