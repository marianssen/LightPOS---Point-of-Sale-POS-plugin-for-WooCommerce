const printButton = document.getElementById('minimal-pos-print-receipt');
if (printButton) {
	printButton.addEventListener('click', function () {
		window.print();
	});
}

window.addEventListener('load', function () {
	window.print();
});
