<?php

namespace App\Models;

use App\Models\Concerns\DelTaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/** Refacción o accesorio del catálogo del taller. Las existencias se llevan por sucursal. */
class Producto extends Model
{
    use DelTaller;

    /** Calidades de pantalla más comunes (se puede escribir otra). */
    public const CALIDADES = ['Original', 'Original con marco', 'OLED', 'Incell', 'TFT', 'AAA', 'Genérica', 'Service Pack'];

    public const CATEGORIAS = ['Pantallas', 'Baterías', 'Centros de carga', 'Tapas', 'Cámaras', 'Flex', 'Accesorios', 'Micas', 'Fundas', 'Cargadores', 'Otro'];

    protected $fillable = ['codigo', 'nombre', 'categoria', 'departamento', 'marca', 'modelos', 'calidad', 'costo', 'precio', 'precio_locatario', 'minimo', 'maximo', 'por_completar'];

    protected $hidden = ['imagen'];

    protected static function booted(): void
    {
        static::deleted(fn (Producto $p) => $p->imagen && Storage::disk('public')->delete($p->imagen));
    }

    protected function casts(): array
    {
        return ['costo' => 'decimal:2', 'precio' => 'decimal:2', 'precio_locatario' => 'decimal:2', 'minimo' => 'integer', 'maximo' => 'integer', 'por_completar' => 'boolean'];
    }

    /** El código como se compara: sin espacios a los lados ni diferencia de mayúsculas. */
    public static function claveCodigo(?string $codigo): string
    {
        return mb_strtolower(trim((string) $codigo));
    }

    /** El producto del taller que ya tiene ese código, sin contar a {$menos}. */
    public static function conCodigo(?string $codigo, ?int $menos = null): ?self
    {
        $clave = static::claveCodigo($codigo);

        return $clave === '' ? null : static::whereRaw('LOWER(TRIM(codigo)) = ?', [$clave])
            ->when($menos, fn ($q) => $q->where('id', '!=', $menos))->first();
    }

    /** Precio según a quién se le vende; si no tiene precio de locatario, el de cliente final. */
    public function precioPara(string $tipoVenta): float
    {
        return $tipoVenta === Venta::LOCATARIO && $this->precio_locatario !== null
            ? (float) $this->precio_locatario
            : (float) $this->precio;
    }

    /** Dirección de su imagen, o null si no tiene. */
    public function imagenUrl(): ?string
    {
        return $this->imagen ? Storage::disk('public')->url($this->imagen) : null;
    }

    /** Existencia en la sucursal en la que se está trabajando. */
    public function existencia(): HasOne
    {
        return $this->hasOne(Existencia::class);
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(Movimiento::class);
    }
}
