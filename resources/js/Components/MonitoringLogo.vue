<template>
  <div class="monitoring-logo" :class="size">
    <img 
      src="/images/logo-alt.png" 
      alt="WatchTowerX Logo" 
      class="logo-image"
    />
  </div>
</template>

<script setup>
defineProps({
  size: {
    type: String,
    default: 'large',
    validator: (value) => ['small', 'medium', 'large'].includes(value)
  },
  showText: {
    type: Boolean,
    default: true
  }
})
</script>

<style scoped>
.monitoring-logo {
  display: flex;
  align-items: center;
  gap: 1rem;
  color: #e6eef6;
}

.logo-image {
  flex-shrink: 0;
  object-fit: contain;
  border-radius: 4px;
}

/* Size variants */
.small .logo-image {
  width: 40px;
  height: 40px;
}

.small .logo-title {
  font-size: 1rem;
  margin: 0;
}

.small .logo-subtitle {
  font-size: 0.75rem;
  margin: 0;
}

.medium .logo-image {
  width: 48px;
  height: 48px;
}

.medium .logo-title {
  font-size: 1.25rem;
  margin: 0;
  font-weight: 600;
}

.medium .logo-subtitle {
  font-size: 0.875rem;
  margin: 0;
  color: #9aa4b2;
}

.large .logo-image {
  width: 200px;
  height: 200px;
}

.large .logo-title {
  font-size: 1.5rem;
  margin: 0;
  font-weight: 600;
}

.large .logo-subtitle {
  font-size: 1rem;
  margin: 0;
  color: #9aa4b2;
}

.logo-text {
  display: flex;
  flex-direction: column;
}

/* Subtle hover effect for the logo */
.logo-image {
  transition: transform 0.2s ease, opacity 0.2s ease;
}

.logo-image:hover {
  transform: scale(1.05);
  opacity: 0.95;
}

/* Responsive adjustments */
@media (max-width: 480px) {
  .monitoring-logo {
    flex-direction: column;
    text-align: center;
    gap: 0.5rem;
  }
}
</style>