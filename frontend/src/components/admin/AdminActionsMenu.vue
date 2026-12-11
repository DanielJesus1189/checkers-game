<template>
  <details class="relative">
    <summary class="cursor-pointer rounded-md border px-3 py-1.5 text-sm hover:bg-muted">
      Ações
    </summary>
    <div class="absolute right-0 z-10 mt-1 grid min-w-44 gap-1 rounded-md border bg-background p-2 shadow-lg">
      <slot />
    </div>
  </details>
</template>
