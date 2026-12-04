<?php

namespace App\Mcp\Tools;

use App\Mcp\ProductCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('cambiar_estado_producto')]
#[Description('Oculta, vuelve a publicar, da de baja (archiva) o recupera un producto. ocultar: deja de verse en la tienda pero conserva todo. publicar: vuelve a verse. baja: lo archiva como "eliminar" del panel (no se borra nada, se conserva el historial). recuperar: deshace una baja. Antes de "baja" confirmá con la persona.')]
#[IsDestructive]
class CambiarEstadoProducto extends ProductTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'producto' => $schema->string()->description('Id, código de barras o nombre exacto del producto.')->required(),
            'accion' => $schema->string()->enum(['ocultar', 'publicar', 'baja', 'recuperar'])->required(),
        ];
    }

    protected function run(Request $request): string
    {
        $data = $request->validate([
            'producto' => ['required', 'string', 'max:255'],
            'accion' => ['required', 'in:ocultar,publicar,baja,recuperar'],
        ]);
        // "recuperar" tiene que poder encontrar productos dados de baja.
        $product = ProductCatalog::findProduct($data['producto'], includeArchived: true);
        if (! $product->active && $data['accion'] !== 'recuperar') {
            throw new \RuntimeException("\"{$product->name}\" está dado de baja. Primero recuperalo.");
        }

        [$attrs, $text] = match ($data['accion']) {
            'ocultar' => [['hidden' => true], 'oculto en la tienda (conserva stock y datos)'],
            'publicar' => [['hidden' => false], 'publicado en la tienda'],
            'baja' => [['active' => false], 'dado de baja (archivado; se puede recuperar)'],
            'recuperar' => [['active' => true], 'recuperado'],
        };

        $current = array_intersect_key(['hidden' => (bool) $product->hidden, 'active' => (bool) $product->active], $attrs);
        if ($current == $attrs) {
            return "\"{$product->name}\" ya estaba así (".ProductCatalog::status($product).'). No cambié nada.';
        }

        $before = ProductCatalog::snapshot($product);
        $product->update($attrs);
        $summary = "\"{$product->name}\" {$text}";
        ProductCatalog::record($this->userId($request), $product, $data['accion'], $summary, $before, ProductCatalog::snapshot($product->fresh('variants')));

        $stockNote = $data['accion'] === 'publicar' && ProductCatalog::totalStock($product) <= 0
            ? ' Ojo: no tiene stock, así que la tienda igual no lo muestra hasta que tenga.'
            : '';

        return $summary.'.'.$stockNote;
    }
}
