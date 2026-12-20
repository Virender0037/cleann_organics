@props(['status'])
<span class="sf-chip sf-chip--{{ in_array($status, ['delivered', 'cancelled', 'shipped'], true) ? $status : 'open' }}">{{ ucfirst($status) }}</span>
