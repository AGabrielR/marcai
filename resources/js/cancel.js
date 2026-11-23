export function confirmCancel(customerName, noun = 'agendamento') {
    return confirm(`Cancelar o ${noun} de ${customerName}?`)
}
