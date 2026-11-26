<div class="productos-lista">
    <?php foreach ($productos as $producto): ?>
        <article class="tarjeta-producto"
            data-categoria="<?= escapar_cliente($producto['categoria']) ?>"
            data-producto-id="<?= (int) $producto['id'] ?>"
            data-existencia="<?= (int) $producto['existencia'] ?>">
            <a class="producto-enlace" href="producto.php?id=<?= (int) $producto['id'] ?>"
                aria-label="Ver detalles de <?= escapar_cliente($producto['nombre']) ?>"></a>
            <div class="producto-foto">
                <?php if (!empty($producto['imagen'])): ?>
                    <img
                        src="<?= escapar_cliente($producto['imagen']) ?>"
                        alt="<?= escapar_cliente($producto['nombre']) ?>"
                        loading="lazy"
                    >
                <?php endif; ?>
                <span class="producto-etiqueta"><?= escapar_cliente($producto['etiqueta']) ?></span>
            </div>
            <div class="producto-info">
                <h3><?= escapar_cliente($producto['nombre']) ?></h3>
                <p>$<?= number_format($producto['precio'], 2, '.', ',') ?></p>
                <p class="producto-existencia">
                    <?= (int) $producto['existencia'] > 0
                        ? 'Existencias: ' . (int) $producto['existencia']
                        : 'Sin existencias' ?>
                </p>
                <form class="producto-agregar" method="post" action="carrito.php">
                    <input type="hidden" name="csrf_token" value="<?= escapar_cliente(token_csrf_cliente()) ?>">
                    <input type="hidden" name="accion" value="agregar">
                    <input type="hidden" name="id_producto" value="<?= (int) $producto['id'] ?>">
                    <label class="solo-lectores" for="cantidad-<?= (int) $producto['id'] ?>">
                        Cantidad de <?= escapar_cliente($producto['nombre']) ?>
                    </label>
                    <input
                        id="cantidad-<?= (int) $producto['id'] ?>"
                        name="cantidad"
                        type="number"
                        min="1"
                        max="<?= (int) $producto['existencia'] ?>"
                        value="1"
                        required
                        <?= (int) $producto['existencia'] === 0 ? 'disabled' : '' ?>
                    >
                    <button
                        class="boton-agregar-carrito"
                        type="submit"
                        <?= (int) $producto['existencia'] === 0 ? 'disabled' : '' ?>
                    >
                        <?= (int) $producto['existencia'] > 0 ? 'Agregar' : 'No disponible' ?>
                    </button>
                </form>
            </div>
        </article>
    <?php endforeach; ?>
</div>
