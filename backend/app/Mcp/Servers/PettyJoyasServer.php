<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\AjustarPreciosCategoria;
use App\Mcp\Tools\BuscarProductos;
use App\Mcp\Tools\CambiarEstadoProducto;
use App\Mcp\Tools\CambiarPrecio;
use App\Mcp\Tools\CambiarStock;
use App\Mcp\Tools\CrearProducto;
use App\Mcp\Tools\EditarProducto;
use App\Mcp\Tools\HistorialCambios;
use App\Mcp\Tools\ListarCategorias;
use App\Mcp\Tools\VerProducto;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Petty Joyas')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
Herramientas para administrar los productos de la joyería Petty Joyas (Puerto Iguazú, Argentina): consultar, cambiar precios y stock, dar de alta, editar, ocultar y dar de baja.
- Hablá en español rioplatense. Los montos son pesos argentinos ENTEROS (48000 = $48.000), nunca centavos.
- Antes de modificar, ubicá el producto con buscar_productos o ver_producto y usá su id: los nombres se pueden repetir.
- El stock de un producto con talles u otras variantes es por variante (cambiar_stock con "variante").
- Cambios masivos de precio: primero ajustar_precios_categoria con confirmar=false, mostrá la vista previa y aplicá con confirmar=true solo si la persona lo confirma.
- Antes de dar de baja un producto, confirmá con la persona. La baja archiva (no borra) y se puede recuperar.
- Los productos de la categoría Oro no llevan descuento por transferencia (eso lo aplica la tienda sola).
- Las fotos no se cargan desde acá: se agregan en el panel (Productos → editar).
TXT)]
class PettyJoyasServer extends Server
{
    protected array $tools = [
        BuscarProductos::class,
        VerProducto::class,
        ListarCategorias::class,
        HistorialCambios::class,
        CambiarPrecio::class,
        AjustarPreciosCategoria::class,
        CambiarStock::class,
        CrearProducto::class,
        EditarProducto::class,
        CambiarEstadoProducto::class,
    ];
}
