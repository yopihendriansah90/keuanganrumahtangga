<?php

namespace App\Services;

use App\Models\HouseholdIntegration;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\AiManager;
use RuntimeException;
use Throwable;

class TenantAi
{
    public function run(User $user, callable $operation): mixed
    {
        $integration = HouseholdIntegration::where('household_id', $user->household_id)->first();
        if (! $integration?->groq_key) {
            throw new RuntimeException('AI tenant belum disiapkan. Gunakan menu bertahap atau minta suami mengatur kunci Groq.');
        }
        $manager = app(AiManager::class);
        try {
            $provider = $manager->build(['name' => 'tenant_'.$user->household_id, 'driver' => 'groq', 'key' => $integration->groq_key]);

            return $operation($provider->name());
        } catch (ValidationException $error) {
            throw $error;
        } catch (Throwable) {
            throw new RuntimeException('AI tenant belum dapat memproses pesan. Periksa kunci/kuota Groq atau gunakan menu bertahap.');
        } finally {
            $manager->flushState();
        }
    }
}
