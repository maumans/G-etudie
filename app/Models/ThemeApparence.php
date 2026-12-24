<?php

namespace App\Models;

use App\Support\Apparence\Reglages;
use App\Support\Apparence\Theme;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un thème de Console › Apparence (chantier « apparence », lot B) : le
 * brouillon partagé, le thème publié ou un ancien publié (historique).
 * Écrit seulement par App\Services\ApparenceService.
 *
 * @property int $id
 * @property string $statut
 * @property string $nom
 * @property array<string, mixed> $reglages
 * @property array<string, mixed> $nuances
 * @property int|null $auteur_id
 * @property Carbon|null $publie_le
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $auteur
 */
#[Fillable(['statut', 'nom', 'reglages', 'nuances', 'auteur_id', 'publie_le'])]
class ThemeApparence extends Model
{
    public const BROUILLON = 'brouillon';

    public const PUBLIE = 'publie';

    public const ARCHIVE = 'archive';

    protected $table = 'themes_apparence';

    protected function casts(): array
    {
        return [
            'reglages' => 'array',
            'nuances' => 'array',
            'publie_le' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    public function theme(): Theme
    {
        return Theme::depuisTableau($this->nuances);
    }

    public function choix(): Reglages
    {
        return Reglages::depuisTableau($this->reglages);
    }
}
